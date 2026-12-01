<?php

namespace App\Services\Tracking;

use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Services\Ai\OpenAiCustomsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LiveRadarTrackingService
{
    // Pemetaan Standar IATA Airline Code ke ICAO untuk Query Transponder ADS-B Global
    public const AIRLINE_IATA_TO_ICAO = [
        'GA' => 'GIA', // Garuda Indonesia
        'QG' => 'CTV', // Citilink
        'SQ' => 'SIA', // Singapore Airlines
        'MH' => 'MAS', // Malaysia Airlines
        'CX' => 'CPA', // Cathay Pacific
        'JT' => 'LNI', // Lion Air
        'ID' => 'BTK', // Batik Air
        'IU' => 'SJV', // Super Air Jet
        'SJ' => 'SJY', // Sriwijaya Air
        '8B' => 'TNU', // TransNusa
        'QZ' => 'AWQ', // AirAsia Indonesia
        'AK' => 'AXM', // AirAsia Malaysia
        'FD' => 'AIQ', // Thai AirAsia
        'D7' => 'XAX', // AirAsia X
        'OD' => 'MXD', // Batik Air Malaysia
        'TR' => 'TGW', // Scoot
        'EK' => 'UAE', // Emirates
        'QR' => 'QTR', // Qatar Airways
        'TG' => 'THA', // Thai Airways
        'JL' => 'JAL', // Japan Airlines
        'NH' => 'ANA', // All Nippon Airways
        'CI' => 'CAL', // China Airlines
        'BR' => 'EVA', // EVA Air
        'CZ' => 'CSN', // China Southern
        'MU' => 'CES', // China Eastern
        'CA' => 'CCA', // Air China
        'KE' => 'KAL', // Korean Air
        'OZ' => 'AAR', // Asiana Airlines
        'PR' => 'PAL', // Philippine Airlines
        'VN' => 'HVN', // Vietnam Airlines
        'FX' => 'FDX', // FedEx Express
        '5X' => 'UPS', // UPS Airlines
        'CV' => 'CLX', // Cargolux
        'PO' => 'PAC', // Polar Air Cargo
        'LH' => 'DLH', // Lufthansa Cargo
        'KL' => 'KLM', // KLM Royal Dutch
        'AF' => 'AFR', // Air France
        'BA' => 'BAW', // British Airways
        'TK' => 'THY', // Turkish Airlines
        'SV' => 'SVA', // Saudia Cargo
    ];

    protected OpenAiCustomsService $aiService;
    protected GlobalGeoLocationService $geoService;

    public function __construct(OpenAiCustomsService $aiService, GlobalGeoLocationService $geoService)
    {
        $this->aiService = $aiService;
        $this->geoService = $geoService;
    }

    /**
     * Deteksi Realtime Kedatangan (ETA & Status Sandar/Landed) via Global Seaports & Airports APIs
     */
    public function detectArrival(Shipment $shipment): array
    {
        $isAir = $shipment->is_air_freight;

        if ($isAir) {
            return $this->detectFlightArrival($shipment);
        }

        return $this->detectVesselArrival($shipment);
    }

    /**
     * 1. Deteksi Realtime Penerbangan Udara Kargo Dunia via ADS-B (adsb.lol + OpenSky Network) & Flight Status API
     */
    protected function detectFlightArrival(Shipment $shipment): array
    {
        $callsignRaw = strtoupper(trim($shipment->voyage_no ?: ''));
        $awb = trim($shipment->nomor_bl_awb ?: '');
        $aircraftName = trim($shipment->nama_kapal ?: '');

        $callsign = $this->resolveCallsign($callsignRaw, $awb, $aircraftName);

        // Resolusi Bandara Asal & Tujuan via Global OpenStreetMap & IATA API
        $originAirport = $this->geoService->resolveAirport($shipment->pelabuhan_muat ?: 'SIN');
        $destAirport = $this->geoService->resolveAirport($shipment->pelabuhan_bongkar ?: 'CGK');

        $liveState = null;
        $flightSchedule = $this->queryFlightStatusApi($callsignRaw ?: $callsign, $callsign);
        $source = 'OpenSky Network Live Telemetry (ADS-B Global Transponder)';

        if ($callsign) {
            $liveState = $this->queryAdsbLolState($callsign);
            if ($liveState) {
                $source = 'adsb.lol Live ADS-B Global Transponder (Real-Time)';
            } else {
                $liveState = $this->queryOpenSkyState($callsign, $originAirport, $destAirport);
            }
        }

        $now = Carbon::now();

        if ($liveState) {
            $lat = $liveState['lat'];
            $lon = $liveState['lon'];
            $altitude = $liveState['altitude_m'];
            $velocityKmh = $liveState['velocity_kmh'];
            $onGround = $liveState['on_ground'];
            $distKm = $this->calculateHaversineDistance($lat, $lon, $destAirport['lat'], $destAirport['lon']);
            $locLabel = $this->geoService->resolveAirspaceLocation($lat, $lon, $destAirport, $onGround);

            // Jika pesawat sudah di darat dan jarak ke bandara tujuan < 25 km -> ATA Mendarat
            if ($onGround && $distKm <= 25) {
                $actualArrival = $flightSchedule['ata'] ?? $now;
                $shipment->actual_arrival_date = $actualArrival;
                $shipment->catatan = "Terdeteksi mendarat di {$destAirport['name']} pada " . $actualArrival->format('d/m/Y H:i') . " WIB via {$source}.";
                $shipment->save();

                $this->recordEvent($shipment, 'VESSEL_ARRIVED', "Kargo udara {$callsign} mendarat di {$destAirport['name']} ({$source})");

                return [
                    'success' => true,
                    'is_arrived' => true,
                    'is_estimated' => false,
                    'mode' => 'AIR',
                    'flight_or_vessel' => $callsign,
                    'status' => 'TIBA / MENDARAT (ATA)',
                    'badge' => 'ATA Mendarat',
                    'eta_date' => $shipment->eta_date?->format('Y-m-d H:i'),
                    'actual_arrival_date' => $actualArrival->format('Y-m-d H:i'),
                    'eta_display' => 'Tiba / Mendarat ' . $actualArrival->format('d/m H:i'),
                    'source' => $source,
                    'position' => [
                        'lat' => $lat,
                        'lon' => $lon,
                        'altitude_m' => $altitude,
                        'speed' => $velocityKmh,
                        'speed_unit' => 'km/h',
                        'speed_kmh' => $velocityKmh,
                        'is_estimated' => false,
                        'distance_to_dest_km' => round($distKm, 1),
                        'distance_km' => round($distKm, 1),
                        'progress_pct' => 100,
                        'origin' => $originAirport['name'],
                        'origin_lat' => $originAirport['lat'],
                        'origin_lon' => $originAirport['lon'],
                        'destination' => $destAirport['name'],
                        'dest_lat' => $destAirport['lat'],
                        'dest_lon' => $destAirport['lon'],
                        'location_label' => $locLabel,
                    ],
                    'explanation' => "Pesawat kargo {$callsign} telah mendarat di {$destAirport['name']} (via {$source}). Status kepabeanan siap dialihkan ke penjaluran impor TPS Bandara.",
                ];
            }

            // Pesawat sedang mengudara (In-Flight) -> Hitung Realtime ETA (prioritaskan Flight API jika tersedia)
            $speed = max(250, $velocityKmh);
            $hoursRemaining = $distKm / $speed;
            $calculatedEta = $flightSchedule['eta'] ?? $now->copy()->addMinutes((int) round($hoursRemaining * 60));

            $totalFlightDist = max(1, $this->calculateHaversineDistance($originAirport['lat'], $originAirport['lon'], $destAirport['lat'], $destAirport['lon']));
            $progressPct = min(98, max(5, round((($totalFlightDist - $distKm) / $totalFlightDist) * 100)));

            $shipment->eta_date = $calculatedEta;
            $shipment->catatan = "Posisi radar terkini ({$source}): {$lat}, {$lon} ({$locLabel}, Ketinggian {$altitude}m, Kecepatan {$velocityKmh} km/jam). Sisa jarak: " . round($distKm, 1) . " km. Perkiraan mendarat: " . $calculatedEta->format('d/m/Y H:i') . " WIB.";
            $shipment->save();

            $this->recordEvent($shipment, 'REALTIME_ETA_DETECTED', "Realtime ETA pesawat {$callsign}: " . $calculatedEta->format('d/m H:i') . " ({$source})");

            return [
                'success' => true,
                'is_arrived' => false,
                'is_estimated' => false,
                'mode' => 'AIR',
                'flight_or_vessel' => $callsign,
                'status' => 'DALAM PENERBANGAN',
                'badge' => 'Mengudara (Live)',
                'eta_date' => $calculatedEta->format('Y-m-d H:i'),
                'actual_arrival_date' => null,
                'eta_display' => $calculatedEta->format('d/m/Y H:i'),
                'source' => $source,
                'position' => [
                    'lat' => $lat,
                    'lon' => $lon,
                    'altitude_m' => $altitude,
                    'speed' => $velocityKmh,
                    'speed_unit' => 'km/h',
                    'speed_kmh' => $velocityKmh,
                    'is_estimated' => false,
                    'distance_to_dest_km' => round($distKm, 1),
                    'distance_km' => round($distKm, 1),
                    'progress_pct' => $progressPct,
                    'origin' => $originAirport['name'],
                    'origin_lat' => $originAirport['lat'],
                    'origin_lon' => $originAirport['lon'],
                    'destination' => $destAirport['name'],
                    'dest_lat' => $destAirport['lat'],
                    'dest_lon' => $destAirport['lon'],
                    'location_label' => $locLabel,
                ],
                'explanation' => "Pesawat {$callsign} terdeteksi aktif mengudara via {$source} di {$locLabel} menuju {$destAirport['name']}. Sisa jarak " . round($distKm, 1) . " km dengan perkiraan tiba pukul " . $calculatedEta->format('H:i') . " WIB.",
            ];
        }

        // Jika ADS-B belum menangkap transponder namun Flight Status API komersial mengembalikan jadwal/ATA riil
        if ($flightSchedule && (!empty($flightSchedule['eta']) || !empty($flightSchedule['ata']))) {
            $isArrived = !empty($flightSchedule['ata']) || ($flightSchedule['status'] ?? '') === 'landed';
            $etaDate = $flightSchedule['eta'] ?? $shipment->eta_date ?? $now->copy()->addHours(4);
            $ataDate = $flightSchedule['ata'] ?? ($isArrived ? $etaDate : null);

            $shipment->eta_date = $etaDate;
            if ($ataDate) {
                $shipment->actual_arrival_date = $ataDate;
            }
            $shipment->save();

            $flightSource = $flightSchedule['source'] ?? 'Live Flight Status API';
            $progressPct = $isArrived ? 100 : 50;
            $currentLat = $isArrived ? $destAirport['lat'] : ($originAirport['lat'] + $destAirport['lat']) / 2;
            $currentLon = $isArrived ? $destAirport['lon'] : ($originAirport['lon'] + $destAirport['lon']) / 2;
            $locLabel = $this->geoService->resolveAirspaceLocation($currentLat, $currentLon, $destAirport, $isArrived);
            $distKm = $this->calculateHaversineDistance($currentLat, $currentLon, $destAirport['lat'], $destAirport['lon']);

            $this->recordEvent($shipment, $isArrived ? 'VESSEL_ARRIVED' : 'REALTIME_ETA_DETECTED', "Status penerbangan {$callsign} diperbarui via {$flightSource}");

            return [
                'success' => true,
                'is_arrived' => $isArrived,
                'is_estimated' => false,
                'mode' => 'AIR',
                'flight_or_vessel' => $callsign,
                'status' => $isArrived ? 'TIBA / MENDARAT (ATA)' : 'SESUAI JADWAL MASKAPAI',
                'badge' => $isArrived ? 'ATA Mendarat' : 'Live Schedule',
                'eta_date' => $etaDate?->format('Y-m-d H:i'),
                'actual_arrival_date' => $ataDate?->format('Y-m-d H:i'),
                'eta_display' => $isArrived ? 'Mendarat ' . $ataDate->format('d/m H:i') : $etaDate->format('d M Y, H:i'),
                'source' => $flightSource,
                'position' => [
                    'lat' => round($currentLat, 4),
                    'lon' => round($currentLon, 4),
                    'altitude_m' => null,
                    'speed' => null,
                    'speed_unit' => null,
                    'speed_kmh' => null,
                    'is_estimated' => false,
                    'distance_to_dest_km' => $isArrived ? 0 : round($distKm, 1),
                    'distance_km' => $isArrived ? 0 : round($distKm, 1),
                    'progress_pct' => $progressPct,
                    'origin' => $originAirport['name'],
                    'origin_lat' => $originAirport['lat'],
                    'origin_lon' => $originAirport['lon'],
                    'destination' => $destAirport['name'],
                    'dest_lat' => $destAirport['lat'],
                    'dest_lon' => $destAirport['lon'],
                    'location_label' => $locLabel,
                ],
                'explanation' => $isArrived
                    ? "Penerbangan {$callsign} terkonfirmasi mendarat di {$destAirport['name']} via {$flightSource}."
                    : "Jadwal penerbangan {$callsign} terverifikasi via {$flightSource}. Estimasi tiba: " . $etaDate->format('d M Y, H:i') . " WIB.",
            ];
        }

        // Fallback: Estimasi penerbangan berdasarkan koordinat bandara internasional resmi
        return $this->fallbackAirEstimate($shipment, $callsign, $originAirport, $destAirport);
    }

    /**
     * 2. Deteksi Posisi & ETA Kapal Pelayaran Laut (Live AIS Multi-Provider, atau Estimated Schedule Model)
     */
    protected function detectVesselArrival(Shipment $shipment): array
    {
        $vesselName = strtoupper(trim($shipment->nama_kapal ?: 'KAPAL BELUM DISET'));
        $voyage = trim($shipment->voyage_no ?: '');
        $identifiers = $this->extractVesselIdentifiers($shipment);

        // Resolusi Pelabuhan Muat & Pelabuhan Bongkar Seluruh Dunia
        $pol = $this->geoService->resolvePort($shipment->pelabuhan_muat ?: 'SGSIN');
        $pod = $this->geoService->resolvePort($shipment->pelabuhan_bongkar ?: 'IDTPP');
        $now = Carbon::now();

        $etaDate = $shipment->eta_date;
        $ataDate = $shipment->actual_arrival_date;

        // Cek apakah Live Maritime AIS provider terkonfigurasi secara eksplisit (via Setting / .env)
        $aisProvider = strtolower(trim((string) config('services.radar.ais_provider', 'aisstream')));
        $aisUrl = trim((string) config('services.radar.ais_api_url', ''));
        $aisKey = trim((string) config('services.radar.ais_api_key', ''));
        $liveAis = null;
        if ($aisKey !== '' && $aisProvider === 'aisstream') {
            $liveAis = $this->queryAisStreamWebSocket($identifiers, $pol, $pod, $aisKey);
        } elseif ($aisUrl !== '' && $aisKey !== '') {
            $liveAis = $this->queryLiveAisPosition($identifiers, $aisUrl, $aisKey, $aisProvider);
        }

        // Hitung total jarak rute laut (Nautical Miles & Kilometer)
        $distKm = $this->calculateHaversineDistance($pol['lat'], $pol['lon'], $pod['lat'], $pod['lon']);
        $distNm = max(1, $distKm / 1.852); // 1 NM = 1.852 km

        // Kecepatan estimasi jadwal standar hanya untuk fallback bila ETA & AIS tidak tersedia
        $scheduleModelKnots = 16.0;
        $totalVoyageHours = max(1, $distNm / $scheduleModelKnots);

        // Tanggal keberangkatan ETD / BL
        $departureDate = $shipment->etd_date ?? ($shipment->tgl_bl_awb ? Carbon::parse($shipment->tgl_bl_awb) : $now->copy()->subDays(4));

        $isArrived = false;
        $progressPct = 50;

        if ($liveAis) {
            $currentLat = $liveAis['lat'];
            $currentLon = $liveAis['lon'];
            $reportedSpeed = $liveAis['speed_knots'];
            $remainingKm = $this->calculateHaversineDistance($currentLat, $currentLon, $pod['lat'], $pod['lon']);
            $remainingNm = round($remainingKm / 1.852, 1);
            $source = $liveAis['source'] ?? ('Live Telemetry (' . strtoupper($aisProvider) . ' Maritime AIS)');
            $isEstimated = false;

            $navStatusUpper = strtoupper((string) ($liveAis['nav_status'] ?? ''));
            $mooredNearPod = $remainingNm <= 15 && (str_contains($navStatusUpper, 'MOOR') || str_contains($navStatusUpper, 'ANCHOR') || ($reportedSpeed !== null && $reportedSpeed < 0.8));

            if ($ataDate || $remainingNm <= 5 || $mooredNearPod) {
                $isArrived = true;
                $progressPct = 100;
                $remainingNm = 0;
                if (!$shipment->actual_arrival_date) {
                    $shipment->actual_arrival_date = $now;
                }
            } else {
                $progressPct = (int) min(98, max(5, round((($distNm - $remainingNm) / $distNm) * 100)));
                if (!empty($liveAis['eta'])) {
                    $shipment->eta_date = $liveAis['eta'];
                } elseif ($reportedSpeed !== null && $reportedSpeed > 1.0) {
                    $hoursLeft = $remainingNm / $reportedSpeed;
                    $shipment->eta_date = $now->copy()->addMinutes((int) round($hoursLeft * 60));
                }
            }

            $shipment->catatan = trim("Posisi AIS terkini ({$source}): {$currentLat}, {$currentLon}" . ($reportedSpeed !== null ? " • Kecepatan {$reportedSpeed} Knots" : '') . " • Sisa {$remainingNm} NM.");
            $shipment->save();
            $etaDate = $shipment->eta_date;
        } else {
            if ($ataDate) {
                $isArrived = true;
                $progressPct = 100;
            } elseif ($etaDate && $etaDate->isFuture()) {
                $totalHours = max(1, $departureDate->diffInHours($etaDate));
                $elapsedHours = max(0, $departureDate->diffInHours($now));
                $progressPct = min(96, max(15, (int) round(($elapsedHours / $totalHours) * 100)));
                $isArrived = false;
            } elseif ($etaDate && $etaDate->isPast()) {
                $isArrived = true;
                $progressPct = 100;
                if (!$shipment->actual_arrival_date) {
                    $shipment->actual_arrival_date = $etaDate;
                    $shipment->save();
                }
            } else {
                $calculatedEta = $departureDate->copy()->addHours((int) round($totalVoyageHours));
                $shipment->eta_date = $calculatedEta;
                $elapsedHours = max(0, $departureDate->diffInHours($now));
                $progressPct = min(96, max(15, (int) round(($elapsedHours / $totalVoyageHours) * 100)));
                $shipment->save();
            }

            // Koordinat posisi perkiraan di laut (Interpolasi rute pelayaran maritim)
            $currentLat = $pol['lat'] + (($pod['lat'] - $pol['lat']) * ($progressPct / 100));
            $currentLon = $pol['lon'] + (($pod['lon'] - $pol['lon']) * ($progressPct / 100));
            $reportedSpeed = null;
            $remainingNm = round($distNm * (1 - ($progressPct / 100)));
            $source = ($aisKey !== '' && ($aisProvider === 'aisstream' || $aisUrl !== ''))
                ? 'Estimated (Port Coordinate & Schedule Model — Sinyal AIS kapal tidak ditemukan)'
                : 'Estimated (Port Coordinate & Schedule Model — AIS API Key belum dikonfigurasi di Setting)';
            $isEstimated = true;
        }

        // Resolusi Nama Laut/Samudra Resmi Dunia via MarineRegions IHO API
        $locationLabel = $this->geoService->resolveSeaLocation($currentLat, $currentLon, $pod, $progressPct);

        $displayEta = $isArrived
            ? 'Tiba / Sandar ' . ($shipment->actual_arrival_date ?: $etaDate ?: $now)->format('d/m H:i')
            : ($shipment->eta_date ?: $now)->format('d M Y, H:i');

        $eventCode = $isArrived ? 'VESSEL_ARRIVED' : ($isEstimated ? 'RADAR_SEA_ESTIMATE' : 'REALTIME_ETA_DETECTED');
        $eventNote = $isArrived
            ? "Kapal {$vesselName} sandar di {$pod['name']} ({$source})"
            : "Pemantauan rute kapal {$vesselName} ({$progressPct}%, sisa {$remainingNm} NM) - {$source}";
        $this->recordEvent($shipment, $eventCode, $eventNote);

        return [
            'success' => true,
            'is_arrived' => $isArrived,
            'is_estimated' => $isEstimated,
            'mode' => 'SEA',
            'flight_or_vessel' => $vesselName . ($voyage ? " / {$voyage}" : ''),
            'status' => $isArrived ? 'SANDAR / TIBA (ATA)' : "DALAM PELAYARAN LAUT ({$progressPct}%)",
            'badge' => $isArrived ? 'ATA Sandar' : ($isEstimated ? 'Estimasi Rute' : 'Live AIS'),
            'eta_date' => $shipment->eta_date?->format('Y-m-d H:i'),
            'actual_arrival_date' => $shipment->actual_arrival_date?->format('Y-m-d H:i'),
            'eta_display' => $displayEta,
            'source' => $source,
            'position' => [
                'lat' => round($currentLat, 4),
                'lon' => round($currentLon, 4),
                'speed' => $reportedSpeed,
                'speed_unit' => $reportedSpeed !== null ? 'Knots' : null,
                'speed_knots' => $reportedSpeed,
                'is_estimated' => $isEstimated,
                'progress_pct' => $progressPct,
                'distance_nm' => $remainingNm,
                'distance_km' => round($remainingNm * 1.852),
                'origin' => $pol['name'],
                'origin_lat' => $pol['lat'],
                'origin_lon' => $pol['lon'],
                'destination' => $pod['name'],
                'dest_lat' => $pod['lat'],
                'dest_lon' => $pod['lon'],
                'location_label' => $locationLabel,
            ],
            'explanation' => $isArrived
                ? "Kapal {$vesselName} telah tiba dan terverifikasi sandar di area {$pod['name']} ({$source}). Kontainer siap ditebus DO dan diteruskan ke penjaluran pabean."
                : "Kapal {$vesselName} dipantau pada rute {$locationLabel} menuju {$pod['name']} (Sisa jarak: {$remainingNm} NM, {$source}). Perkiraan sandar dermaga: {$displayEta} WIB.",
        ];
    }

    /**
     * Ekstrak IMO (7 digit), MMSI (9 digit), dan nama kapal bersih dari data shipment
     *
     * @return array{vessel_name: string, clean_name: string, imo: ?string, mmsi: ?string}
     */
    protected function extractVesselIdentifiers(Shipment $shipment): array
    {
        $rawName = strtoupper(trim((string) ($shipment->nama_kapal ?? '')));
        $blob = strtoupper(trim(($shipment->nama_kapal ?? '') . ' ' . ($shipment->voyage_no ?? '') . ' ' . ($shipment->catatan ?? '')));

        $imo = null;
        if (preg_match('/\bIMO[\s:\-#]*(\d{7})\b/', $blob, $m)) {
            $imo = $m[1];
        }

        $mmsi = null;
        if (preg_match('/\bMMSI[\s:\-#]*(\d{9})\b/', $blob, $m)) {
            $mmsi = $m[1];
        }

        $cleanName = preg_replace('/\b(IMO|MMSI)[\s:\-#]*\d+\b/i', '', $rawName);
        $cleanName = trim((string) preg_replace('/^(MV|M\/V|KM|MT|KMP|SS)\.?\s+/i', '', (string) $cleanName));

        return [
            'vessel_name' => $rawName,
            'clean_name' => $cleanName ?: $rawName,
            'imo' => $imo,
            'mmsi' => $mmsi,
        ];
    }

    /**
     * Query AIS maritim live gratis via AISStream.io WebSocket (wss://stream.aisstream.io/v0/stream)
     * Tanpa paket Node/composer tambahan — memakai RFC 6455 lightweight TLS WebSocket client bawaan PHP.
     *
     * @param  array{vessel_name: string, clean_name: string, imo: ?string, mmsi: ?string}  $identifiers
     */
    protected function queryAisStreamWebSocket(array $identifiers, array $pol, array $pod, string $apiKey): ?array
    {
        $mmsi = $identifiers['mmsi'] ?? null;
        $targetName = strtoupper(trim((string) ($identifiers['clean_name'] ?? '')));

        if (!$mmsi && $targetName === '') {
            return null;
        }

        $timeout = max(3, min(8, (int) config('services.radar.timeout', 5)));
        $errno = 0;
        $errstr = '';

        $fp = @stream_socket_client('tls://stream.aisstream.io:443', $errno, $errstr, $timeout);
        if (!$fp) {
            Log::warning("AISStream WebSocket connection failed ({$errno}): {$errstr}");
            return null;
        }

        try {
            stream_set_timeout($fp, $timeout);
            $secKey = base64_encode(random_bytes(16));
            $handshake = "GET /v0/stream HTTP/1.1\r\n"
                . "Host: stream.aisstream.io\r\n"
                . "Upgrade: websocket\r\n"
                . "Connection: Upgrade\r\n"
                . "Sec-WebSocket-Key: {$secKey}\r\n"
                . "Sec-WebSocket-Version: 13\r\n\r\n";

            fwrite($fp, $handshake);

            $headerBuf = '';
            while (!str_contains($headerBuf, "\r\n\r\n") && !feof($fp)) {
                $line = fgets($fp, 1024);
                if ($line === false) {
                    break;
                }
                $headerBuf .= $line;
            }

            if (!str_contains($headerBuf, '101')) {
                return null;
            }

            // Susun bounding box rute POL <-> POD atau filter MMSI spesifik
            $minLat = max(-90, min((float) $pol['lat'], (float) $pod['lat']) - 5);
            $maxLat = min(90, max((float) $pol['lat'], (float) $pod['lat']) + 5);
            $minLon = max(-180, min((float) $pol['lon'], (float) $pod['lon']) - 5);
            $maxLon = min(180, max((float) $pol['lon'], (float) $pod['lon']) + 5);

            $subscribe = [
                'APIKey' => $apiKey,
                'BoundingBoxes' => $mmsi ? [[[-90, -180], [90, 180]]] : [[[$minLat, $minLon], [$maxLat, $maxLon]]],
                'FilterMessageTypes' => ['PositionReport'],
            ];
            if ($mmsi) {
                $subscribe['FiltersShipMMSI'] = [$mmsi];
            }

            $payloadJson = (string) json_encode($subscribe);
            $this->writeWebSocketTextFrame($fp, $payloadJson);

            $deadline = microtime(true) + $timeout;
            while (microtime(true) < $deadline && !feof($fp)) {
                $frame = $this->readWebSocketFrame($fp);
                if ($frame === null || $frame === '') {
                    continue;
                }

                $decoded = json_decode($frame, true);
                if (!is_array($decoded)) {
                    continue;
                }

                $parsed = $this->parseAisStreamMessage($decoded, $mmsi, $targetName);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AISStream WebSocket read exception: ' . $e->getMessage());
        } finally {
            @fclose($fp);
        }

        return null;
    }

    /**
     * Parse pesan JSON PositionReport dari AISStream.io WebSocket.
     *
     * @param  array<string, mixed>  $decoded
     */
    public function parseAisStreamMessage(array $decoded, ?string $targetMmsi, string $targetName): ?array
    {
        $meta = $decoded['MetaData'] ?? [];
        $report = $decoded['Message']['PositionReport'] ?? null;
        if (!is_array($report)) {
            return null;
        }

        $msgMmsi = isset($meta['MMSI']) ? (string) $meta['MMSI'] : null;
        $msgName = strtoupper(trim((string) ($meta['ShipName'] ?? '')));

        $matched = false;
        if ($targetMmsi && $msgMmsi === $targetMmsi) {
            $matched = true;
        } elseif ($targetName !== '' && $msgName !== '' && (str_contains($msgName, $targetName) || str_contains($targetName, $msgName))) {
            $matched = true;
        }

        if (!$matched) {
            return null;
        }

        $lat = $report['Latitude'] ?? $meta['latitude'] ?? null;
        $lon = $report['Longitude'] ?? $meta['longitude'] ?? null;
        if ($lat === null || $lon === null) {
            return null;
        }

        return [
            'lat' => (float) $lat,
            'lon' => (float) $lon,
            'speed_knots' => isset($report['Sog']) ? round((float) $report['Sog'], 1) : null,
            'eta' => null,
            'nav_status' => isset($report['NavigationalStatus']) ? (string) $report['NavigationalStatus'] : null,
            'destination' => null,
            'source' => 'Live Telemetry (AISStream.io Free Global AIS)',
        ];
    }

    protected function writeWebSocketTextFrame($fp, string $payload): void
    {
        $len = strlen($payload);
        $header = chr(0x81);
        if ($len <= 125) {
            $header .= chr(0x80 | $len);
        } elseif ($len <= 65535) {
            $header .= chr(0x80 | 126) . pack('n', $len);
        } else {
            $header .= chr(0x80 | 127) . pack('J', $len);
        }

        $mask = random_bytes(4);
        $masked = '';
        for ($i = 0; $i < $len; $i++) {
            $masked .= $payload[$i] ^ $mask[$i % 4];
        }

        fwrite($fp, $header . $mask . $masked);
    }

    protected function readWebSocketFrame($fp): ?string
    {
        $b = fread($fp, 2);
        if ($b === false || strlen($b) < 2) {
            return null;
        }

        $len = ord($b[1]) & 0x7F;
        if ($len === 126) {
            $ext = fread($fp, 2);
            $len = $ext !== false && strlen($ext) === 2 ? unpack('n', $ext)[1] : 0;
        } elseif ($len === 127) {
            $ext = fread($fp, 8);
            $len = $ext !== false && strlen($ext) === 8 ? (int) unpack('J', $ext)[1] : 0;
        }

        if ($len <= 0 || $len > 1048576) {
            return null;
        }

        $data = '';
        while (strlen($data) < $len && !feof($fp)) {
            $chunk = fread($fp, $len - strlen($data));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
        }

        return $data;
    }

    /**
     * Query AIS maritim live multi-provider (Datalastic, VesselFinder, MyShipTracking, atau Custom REST)
     *
     * @param  array{vessel_name: string, clean_name: string, imo: ?string, mmsi: ?string}  $identifiers
     */
    protected function queryLiveAisPosition(array $identifiers, string $aisUrl, string $aisKey, string $provider = 'custom'): ?array
    {
        if (empty($identifiers['vessel_name']) && empty($identifiers['imo']) && empty($identifiers['mmsi'])) {
            return null;
        }

        try {
            $timeout = max(2, (int) config('services.radar.timeout', 6));
            $params = [];
            $request = Http::timeout($timeout)->withHeaders(['Accept' => 'application/json']);

            if ($provider === 'datalastic') {
                $params['api-key'] = $aisKey;
                if (!empty($identifiers['imo'])) {
                    $params['imo'] = $identifiers['imo'];
                } elseif (!empty($identifiers['mmsi'])) {
                    $params['mmsi'] = $identifiers['mmsi'];
                } else {
                    $params['name'] = $identifiers['clean_name'];
                }
            } elseif ($provider === 'vesselfinder') {
                $params['userkey'] = $aisKey;
                if (!empty($identifiers['imo'])) {
                    $params['imo'] = $identifiers['imo'];
                } elseif (!empty($identifiers['mmsi'])) {
                    $params['mmsi'] = $identifiers['mmsi'];
                } else {
                    $params['vessel'] = $identifiers['clean_name'];
                }
            } elseif ($provider === 'myshiptracking') {
                $request = $request->withToken($aisKey);
                if (!empty($identifiers['imo'])) {
                    $params['imo'] = $identifiers['imo'];
                } elseif (!empty($identifiers['mmsi'])) {
                    $params['mmsi'] = $identifiers['mmsi'];
                } else {
                    $params['vessel_name'] = $identifiers['clean_name'];
                }
            } else {
                $request = $request->withToken($aisKey);
                $params['vessel'] = $identifiers['vessel_name'];
                if (!empty($identifiers['imo'])) {
                    $params['imo'] = $identifiers['imo'];
                }
                if (!empty($identifiers['mmsi'])) {
                    $params['mmsi'] = $identifiers['mmsi'];
                }
            }

            $response = $request->get($aisUrl, $params);
            if (!$response->successful()) {
                return null;
            }

            $json = $response->json();
            if (!is_array($json)) {
                return null;
            }

            // Normalisasi struktur payload dari berbagai provider AIS
            $row = $json[0]['AIS'] ?? $json['AIS'] ?? $json['data'][0] ?? $json['data'] ?? $json;
            if (!is_array($row)) {
                return null;
            }

            $lat = $row['lat'] ?? $row['LATITUDE'] ?? $row['latitude'] ?? null;
            $lon = $row['lon'] ?? $row['lng'] ?? $row['LONGITUDE'] ?? $row['longitude'] ?? null;

            if ($lat === null || $lon === null) {
                return null;
            }

            $speedRaw = $row['speed_knots'] ?? $row['speed'] ?? $row['SPEED'] ?? $row['sog'] ?? null;
            $etaRaw = $row['eta_UTC'] ?? $row['eta'] ?? $row['ETA'] ?? null;
            $parsedEta = null;
            if (!empty($etaRaw)) {
                try {
                    $parsedEta = Carbon::parse((string) $etaRaw);
                } catch (\Throwable) {
                    $parsedEta = null;
                }
            }

            return [
                'lat' => (float) $lat,
                'lon' => (float) $lon,
                'speed_knots' => $speedRaw !== null ? round((float) $speedRaw, 1) : null,
                'eta' => $parsedEta,
                'nav_status' => $row['nav_status'] ?? $row['NAVSTAT'] ?? $row['status'] ?? null,
                'destination' => $row['destination'] ?? $row['DESTINATION'] ?? null,
                'source' => 'Live Telemetry (' . ucfirst($provider) . ' Maritime AIS)',
            ];
        } catch (\Throwable $e) {
            Log::warning('Maritime AIS API query failed (falling back to Estimated model): ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query data live ADS-B cepat & spesifik via adsb.lol API (tanpa API key, berbasis callsign)
     */
    protected function queryAdsbLolState(string $callsign): ?array
    {
        $baseUrl = rtrim((string) config('services.radar.adsb_lol_url', 'https://api.adsb.lol/v2'), '/');
        if ($baseUrl === '') {
            return null;
        }

        $cleanCallsign = strtoupper(str_replace([' ', '-'], '', $callsign));
        if ($cleanCallsign === '' || $cleanCallsign === 'CARGO-FLIGHT') {
            return null;
        }

        try {
            $timeout = max(2, (int) config('services.radar.timeout', 6));
            $response = Http::withHeaders([
                'User-Agent' => 'GENIE-Logistics-Platform/2.0',
                'Accept' => 'application/json',
            ])->timeout($timeout)->get("{$baseUrl}/callsign/{$cleanCallsign}");

            if ($response->successful()) {
                $ac = $response->json('ac.0');
                if (is_array($ac) && isset($ac['lat'], $ac['lon'])) {
                    $altBaro = $ac['alt_baro'] ?? $ac['alt_geom'] ?? 0;
                    $onGround = ($altBaro === 'ground') || ((float) $altBaro <= 50);
                    $altitudeMeters = $altBaro === 'ground' ? 0.0 : round(((float) $altBaro) * 0.3048, 1);
                    $velocityKmh = round(((float) ($ac['gs'] ?? 0)) * 1.852, 1);

                    return [
                        'callsign' => strtoupper(trim((string) ($ac['flight'] ?? $cleanCallsign))),
                        'country' => 'GLOBAL',
                        'lon' => (float) $ac['lon'],
                        'lat' => (float) $ac['lat'],
                        'altitude_m' => max(0.0, $altitudeMeters),
                        'on_ground' => $onGround,
                        'velocity_kmh' => $velocityKmh,
                        'heading' => (float) ($ac['track'] ?? 0),
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('adsb.lol API query exception: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query data live ADS-B OpenSky Network API (dengan bounding box rute agar payload ringan & cepat)
     */
    protected function queryOpenSkyState(string $callsign, array $originAirport = [], array $destAirport = []): ?array
    {
        try {
            $cleanCallsign = strtoupper(str_replace([' ', '-'], '', $callsign));
            $openskyUrl = (string) config('services.radar.opensky_url', 'https://opensky-network.org/api/states/all');
            $timeout = max(2, (int) config('services.radar.timeout', 6));

            $queryParams = [];
            if (!str_contains($openskyUrl, '?') && isset($originAirport['lat'], $destAirport['lat'])) {
                $queryParams = [
                    'lamin' => max(-90, min((float) $originAirport['lat'], (float) $destAirport['lat']) - 12),
                    'lamax' => min(90, max((float) $originAirport['lat'], (float) $destAirport['lat']) + 12),
                    'lomin' => max(-180, min((float) $originAirport['lon'], (float) $destAirport['lon']) - 12),
                    'lomax' => min(180, max((float) $originAirport['lon'], (float) $destAirport['lon']) + 12),
                ];
            }

            $request = Http::withHeaders([
                'User-Agent' => 'GENIE-Logistics-Platform/2.0',
            ])->timeout($timeout);

            $user = trim((string) config('services.radar.opensky_username', ''));
            $pass = trim((string) config('services.radar.opensky_password', ''));
            if ($user !== '' && $pass !== '') {
                $request = $request->withBasicAuth($user, $pass);
            }

            $response = $request->get($openskyUrl, $queryParams);

            if ($response->successful()) {
                $data = $response->json();
                $states = $data['states'] ?? [];

                foreach ($states as $s) {
                    $cs = strtoupper(trim((string) ($s[1] ?? '')));
                    if (empty($cs)) {
                        continue;
                    }

                    if ($cs === $cleanCallsign || str_contains($cs, $cleanCallsign) || str_contains($cleanCallsign, $cs)) {
                        return [
                            'callsign' => $cs,
                            'country' => $s[2] ?? 'ID',
                            'lon' => (float) ($s[5] ?? 0),
                            'lat' => (float) ($s[6] ?? 0),
                            'altitude_m' => (float) ($s[7] ?? 0),
                            'on_ground' => (bool) ($s[8] ?? false),
                            'velocity_kmh' => round(((float) ($s[9] ?? 0)) * 3.6, 1),
                            'heading' => (float) ($s[10] ?? 0),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('OpenSky Global API query exception: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Query API Status Penerbangan Komersial (AviationStack / AirLabs / Custom JSON) jika dikonfigurasi di Setting
     */
    protected function queryFlightStatusApi(string $flightIataRaw, string $callsign): ?array
    {
        $url = trim((string) config('services.radar.flight_api_url', ''));
        $key = trim((string) config('services.radar.flight_api_key', ''));
        if ($url === '' || $key === '') {
            return null;
        }

        $cleanIata = strtoupper(str_replace([' ', '-'], '', $flightIataRaw ?: $callsign));
        if ($cleanIata === '') {
            return null;
        }

        try {
            $timeout = max(2, (int) config('services.radar.timeout', 6));
            $isAviationStack = str_contains(strtolower($url), 'aviationstack');
            $params = $isAviationStack
                ? ['access_key' => $key, 'flight_iata' => $cleanIata]
                : ['api_key' => $key, 'flight_iata' => $cleanIata];

            $response = Http::timeout($timeout)->get($url, $params);
            if (!$response->successful()) {
                return null;
            }

            $item = $response->json('data.0') ?? $response->json('response') ?? $response->json();
            if (!is_array($item)) {
                return null;
            }

            $arrEst = $item['arrival']['estimated'] ?? $item['arrival']['scheduled'] ?? $item['arr_estimated'] ?? $item['arr_time'] ?? null;
            $arrAct = $item['arrival']['actual'] ?? $item['arr_actual'] ?? null;

            return [
                'status' => strtolower((string) ($item['flight_status'] ?? $item['status'] ?? '')),
                'eta' => $arrEst ? Carbon::parse((string) $arrEst) : null,
                'ata' => $arrAct ? Carbon::parse((string) $arrAct) : null,
                'source' => 'Live Flight Status API',
            ];
        } catch (\Throwable $e) {
            Log::warning('Commercial Flight Status API query failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Fallback kalkulasi penerbangan berdasarkan koordinat bandara internasional & jadwal (Estimated)
     */
    protected function fallbackAirEstimate(Shipment $shipment, string $callsign, array $originAirport, array $destAirport): array
    {
        $now = Carbon::now();
        $etaDate = $shipment->eta_date;

        if (!$etaDate) {
            $etaDate = $now->copy()->addHours(6);
            $shipment->eta_date = $etaDate;
            $shipment->catatan = "Jadwal estimasi penerbangan kargo {$callsign} menuju {$destAirport['name']}: " . $etaDate->format('d/m/Y H:i') . " WIB.";
            $shipment->save();
        }

        $isArrived = $shipment->actual_arrival_date ? true : ($etaDate->isPast() && $etaDate->diffInHours($now) > 2);
        if ($isArrived && !$shipment->actual_arrival_date) {
            $shipment->actual_arrival_date = $etaDate;
            $shipment->save();
        }

        $totalDistKm = $this->calculateHaversineDistance($originAirport['lat'], $originAirport['lon'], $destAirport['lat'], $destAirport['lon']);
        $progressPct = $isArrived ? 100 : min(95, max(15, round(($etaDate->copy()->subHours(6)->diffInHours($now) / 6) * 100)));

        $currentLat = $originAirport['lat'] + (($destAirport['lat'] - $originAirport['lat']) * ($progressPct / 100));
        $currentLon = $originAirport['lon'] + (($destAirport['lon'] - $originAirport['lon']) * ($progressPct / 100));

        $locLabel = $this->geoService->resolveAirspaceLocation($currentLat, $currentLon, $destAirport, $isArrived);
        $source = 'Estimated (Airport Coordinate & Schedule Model)';

        $eventCode = $isArrived ? 'VESSEL_ARRIVED' : 'RADAR_AIR_ESTIMATE';
        $eventNote = $isArrived
            ? "Penerbangan kargo {$callsign} diperkirakan tiba di {$destAirport['name']} ({$source})"
            : "Estimasi posisi penerbangan kargo {$callsign} menuju {$destAirport['name']} ({$progressPct}%) - {$source}";
        $this->recordEvent($shipment, $eventCode, $eventNote);

        return [
            'success' => true,
            'is_arrived' => $isArrived,
            'is_estimated' => true,
            'mode' => 'AIR',
            'flight_or_vessel' => $callsign ?: 'Penerbangan Kargo Udara',
            'status' => $isArrived ? 'TIBA DI BANDARA (ATA)' : "SEDANG MENGUDARA ({$progressPct}%)",
            'badge' => $isArrived ? 'ATA Mendarat' : 'Estimasi Rute',
            'eta_date' => $etaDate->format('Y-m-d H:i'),
            'actual_arrival_date' => $shipment->actual_arrival_date?->format('Y-m-d H:i'),
            'eta_display' => $isArrived ? 'Mendarat ' . ($shipment->actual_arrival_date ?: $etaDate)->format('d/m H:i') : $etaDate->format('d M Y, H:i'),
            'source' => $source,
            'position' => [
                'lat' => round($currentLat, 4),
                'lon' => round($currentLon, 4),
                'altitude_m' => null,
                'speed' => null,
                'speed_unit' => null,
                'speed_kmh' => null,
                'is_estimated' => true,
                'distance_to_dest_km' => round($totalDistKm * (1 - ($progressPct / 100)), 1),
                'distance_km' => round($totalDistKm * (1 - ($progressPct / 100)), 1),
                'progress_pct' => $progressPct,
                'origin' => $originAirport['name'],
                'origin_lat' => $originAirport['lat'],
                'origin_lon' => $originAirport['lon'],
                'destination' => $destAirport['name'],
                'dest_lat' => $destAirport['lat'],
                'dest_lon' => $destAirport['lon'],
                'location_label' => $locLabel,
            ],
            'explanation' => $isArrived
                ? "Penerbangan kargo {$callsign} telah tiba di {$destAirport['name']}. Silakan proses penarikan Delivery Order (DO Udara) dan respon pabean."
                : "Penerbangan kargo {$callsign} dipantau via {$source} di {$locLabel} menuju {$destAirport['name']}. Perkiraan tiba: " . $etaDate->format('d M Y, H:i') . " WIB.",
        ];
    }

    /**
     * Resolusi callsign penerbangan
     */
    protected function resolveCallsign(string $voyageNo, string $awb, string $aircraft): string
    {
        if ($voyageNo) {
            $clean = strtoupper(str_replace(['-', ' '], '', $voyageNo));
            foreach (self::AIRLINE_IATA_TO_ICAO as $iata => $icao) {
                if (str_starts_with($clean, $iata)) {
                    return $icao . substr($clean, strlen($iata));
                }
            }
            return $clean;
        }

        if ($awb) {
            $prefix = substr(preg_replace('/\D/', '', $awb), 0, 3);
            $airlineMap = [
                '126' => 'GIA', // Garuda
                '618' => 'SIA', // Singapore
                '232' => 'MAS', // Malaysia
                '160' => 'CPA', // Cathay
                '990' => 'LNI', // Lion
                '016' => 'UAL', // United
                '220' => 'DLH', // Lufthansa
                '074' => 'KLM', // KLM
            ];
            if (isset($airlineMap[$prefix])) {
                return $airlineMap[$prefix];
            }
        }

        return $aircraft ?: 'CARGO-FLIGHT';
    }

    /**
     * Rumus Haversine untuk menghitung jarak antara 2 koordinat bumi (dalam Kilometer)
     */
    protected function calculateHaversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }

    /**
     * Catat Jejak Audit Event Shipment
     */
    protected function recordEvent(
        Shipment $shipment,
        string $processCode,
        string $description,
        ?string $fromStatus = null,
        ?string $toStatus = null
    ): void {
        try {
            $currentStage = $shipment->status_tahap ?: 'DOC_COLLECTING';
            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => $processCode,
                'from_status' => $fromStatus ?? $currentStage,
                'to_status' => $toStatus ?? $currentStage,
                'actor_id' => auth()->id(),
                'note' => $description,
                'created_at' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat event live tracking: ' . $e->getMessage());
        }
    }
}
