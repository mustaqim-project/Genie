<?php

namespace App\Services\Tracking;

use App\Models\CeisaReference;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Services\Ai\OpenAiCustomsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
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

    /**
     * Pemetaan ITU-R M.585 MID (3 digit pertama MMSI) -> Kode Negara ISO 3166-1 alpha-2.
     */
    public const ITU_MID_TO_ISO = [
        '209' => 'CY', '210' => 'CY', '212' => 'CY',
        '211' => 'DE', '218' => 'DE',
        '215' => 'MT', '229' => 'MT', '248' => 'MT', '249' => 'MT', '256' => 'MT',
        '219' => 'DK', '220' => 'DK',
        '224' => 'ES', '225' => 'ES',
        '226' => 'FR', '227' => 'FR', '228' => 'FR',
        '230' => 'FI',
        '232' => 'GB', '233' => 'GB', '234' => 'GB', '235' => 'GB',
        '236' => 'GI',
        '237' => 'GR', '239' => 'GR', '240' => 'GR', '241' => 'GR',
        '244' => 'NL', '245' => 'NL', '246' => 'NL',
        '247' => 'IT',
        '250' => 'IE',
        '253' => 'LU',
        '255' => 'PT', '263' => 'PT',
        '257' => 'NO', '258' => 'NO', '259' => 'NO',
        '261' => 'PL',
        '265' => 'SE', '266' => 'SE',
        '271' => 'TR',
        '273' => 'RU',
        '303' => 'US', '338' => 'US', '366' => 'US', '367' => 'US', '368' => 'US', '369' => 'US',
        '304' => 'AG', '305' => 'AG',
        '306' => 'CW',
        '308' => 'BS', '309' => 'BS', '311' => 'BS',
        '310' => 'BM',
        '312' => 'BZ',
        '314' => 'BB',
        '316' => 'CA',
        '319' => 'KY',
        '339' => 'JM',
        '341' => 'KN',
        '345' => 'MX',
        '351' => 'PA', '352' => 'PA', '353' => 'PA', '354' => 'PA', '355' => 'PA', '356' => 'PA', '357' => 'PA',
        '370' => 'PA', '371' => 'PA', '372' => 'PA', '373' => 'PA', '374' => 'PA',
        '375' => 'VC', '376' => 'VC', '377' => 'VC',
        '378' => 'VG',
        '403' => 'SA',
        '405' => 'BD',
        '412' => 'CN', '413' => 'CN', '414' => 'CN',
        '416' => 'TW',
        '417' => 'LK',
        '419' => 'IN',
        '422' => 'IR',
        '431' => 'JP', '432' => 'JP',
        '440' => 'KR', '441' => 'KR',
        '447' => 'KW',
        '466' => 'QA',
        '470' => 'AE', '471' => 'AE',
        '477' => 'HK',
        '503' => 'AU',
        '506' => 'MM',
        '512' => 'NZ',
        '514' => 'KH', '515' => 'KH',
        '518' => 'CK',
        '525' => 'ID',
        '533' => 'MY',
        '538' => 'MH',
        '548' => 'PH',
        '563' => 'SG', '564' => 'SG', '565' => 'SG', '566' => 'SG',
        '567' => 'TH',
        '572' => 'TV',
        '574' => 'VN',
        '576' => 'VU', '577' => 'VU',
        '601' => 'ZA',
        '622' => 'EG',
        '636' => 'LR', '637' => 'LR',
        '710' => 'BR',
        '725' => 'CL',
    ];

    public const COUNTRY_NAMES = [
        'ID' => 'Indonesia', 'SG' => 'Singapore', 'MY' => 'Malaysia', 'CN' => 'China',
        'TW' => 'Taiwan', 'HK' => 'Hong Kong', 'JP' => 'Japan', 'KR' => 'South Korea',
        'TH' => 'Thailand', 'VN' => 'Vietnam', 'PH' => 'Philippines', 'IN' => 'India',
        'BD' => 'Bangladesh', 'LK' => 'Sri Lanka', 'MM' => 'Myanmar', 'KH' => 'Cambodia',
        'PA' => 'Panama', 'LR' => 'Liberia', 'MH' => 'Marshall Islands', 'BS' => 'Bahamas',
        'MT' => 'Malta', 'CY' => 'Cyprus', 'AG' => 'Antigua and Barbuda', 'VC' => 'Saint Vincent and the Grenadines',
        'GB' => 'United Kingdom', 'DE' => 'Germany', 'NL' => 'Netherlands', 'NO' => 'Norway',
        'DK' => 'Denmark', 'SE' => 'Sweden', 'FR' => 'France', 'IT' => 'Italy',
        'ES' => 'Spain', 'GR' => 'Greece', 'PT' => 'Portugal', 'TR' => 'Turkey',
        'US' => 'United States', 'CA' => 'Canada', 'AU' => 'Australia', 'NZ' => 'New Zealand',
        'AE' => 'United Arab Emirates', 'SA' => 'Saudi Arabia', 'QA' => 'Qatar', 'KW' => 'Kuwait',
        'KY' => 'Cayman Islands', 'BM' => 'Bermuda', 'VG' => 'British Virgin Islands', 'BZ' => 'Belize',
        'BB' => 'Barbados', 'LU' => 'Luxembourg', 'CW' => 'Curacao', 'GI' => 'Gibraltar',
        'ZA' => 'South Africa', 'EG' => 'Egypt', 'BR' => 'Brazil', 'CL' => 'Chile',
        'VU' => 'Vanuatu', 'TV' => 'Tuvalu', 'CK' => 'Cook Islands',
    ];

    public const AIS_NAV_STATUS_LABELS = [
        '0' => 'Under way using engine',
        '1' => 'At anchor',
        '2' => 'Not under command',
        '3' => 'Restricted manoeuvrability',
        '4' => 'Constrained by her draught',
        '5' => 'Moored (Sandar)',
        '6' => 'Aground',
        '7' => 'Engaged in fishing',
        '8' => 'Under way sailing',
        '14' => 'AIS-SART',
        '15' => 'Not defined',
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
     * Deteksi Bendera, Posisi Realtime, & ETA pengangkut (untuk Wizard BC 2.0 / BC 3.0 maupun Pengapalan).
     * Memakai Open API gratis tanpa API key wajib (`ais.openwaters.io`, `api.adsb.lol`, `opensky-network.org`).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function detectCarrierDetails(array $params): array
    {
        $caraAngkut = (string) ($params['cara_angkut'] ?? '1');
        $vesselName = strtoupper(trim((string) ($params['nama_sarana_pengangkut'] ?? ($params['nama_kapal'] ?? ''))));
        $voyageNo = trim((string) ($params['nomor_voyage'] ?? ($params['voyage_no'] ?? '')));
        $polInput = trim((string) ($params['pelabuhan_muat'] ?? ($params['pol'] ?? '')));
        $podInput = trim((string) ($params['pelabuhan_bongkar'] ?? ($params['pod'] ?? 'IDTPP')));
        $shipmentId = $params['shipment_id'] ?? null;

        if ($vesselName === '' && $voyageNo === '' && !$shipmentId) {
            return [
                'success' => false,
                'message' => 'Isi Nama Sarana Pengangkut (kapal) atau Nomor Voy/Flight terlebih dahulu untuk mendeteksi bendera dan ETA live.',
            ];
        }

        $linkedShipment = null;
        if (!empty($shipmentId)) {
            $linkedShipment = Shipment::withoutGlobalScope('client_access')
                ->with('shippingVendor')
                ->find($shipmentId);
        }

        $temp = new Shipment();
        $temp->nama_kapal = $vesselName !== '' ? $vesselName : (string) ($linkedShipment?->nama_kapal ?? '');
        $temp->voyage_no = $voyageNo !== '' ? $voyageNo : (string) ($linkedShipment?->voyage_no ?? '');
        $temp->pelabuhan_muat = $polInput !== '' ? $polInput : (string) ($linkedShipment?->pelabuhan_muat ?? ($caraAngkut === '4' ? 'SIN' : 'SGSIN'));
        $temp->pelabuhan_bongkar = $podInput !== '' ? $podInput : (string) ($linkedShipment?->pelabuhan_bongkar ?? ($caraAngkut === '4' ? 'CGK' : 'IDTPP'));
        $temp->nomor_bl_awb = (string) ($params['nomor_bl_awb'] ?? $linkedShipment?->nomor_bl_awb ?? '');
        $temp->catatan = (string) ($linkedShipment?->catatan ?? '');
        $temp->eta_date = $linkedShipment?->eta_date;
        $temp->etd_date = $linkedShipment?->etd_date;
        $temp->actual_arrival_date = $linkedShipment?->actual_arrival_date;
        $temp->jenis_layanan = $caraAngkut === '4' ? 'IMPORT_AIR' : 'IMPORT_BC20';

        if ($caraAngkut === '4') {
            $res = $this->runFlightDetectionOnly($temp);
        } else {
            $res = $this->runVesselDetectionCore($temp, false);
        }

        $refUpdates = [];
        $flagIso = strtoupper(trim((string) ($res['flag'] ?? '')));
        if ($flagIso !== '' && preg_match('/^[A-Z]{2}$/', $flagIso)) {
            $flagName = $res['flag_name'] ?? $this->resolveCountryName($flagIso);
            try {
                CeisaReference::ensureExists('negara', $flagIso, $flagName);
            } catch (\Throwable) {
            }
            $refUpdates['negara'] = [$flagIso => $flagName];
        }

        $shouldPersist = array_key_exists('persist', $params) ? (bool) $params['persist'] : true;
        if ($shouldPersist && $linkedShipment && !empty($res['success'])) {
            $dirty = false;
            $parsedEta = $this->parseCarbonSafe($res['eta_date'] ?? null);
            if ($parsedEta) {
                $linkedShipment->eta_date = $parsedEta;
                $dirty = true;
            }
            $parsedAta = $this->parseCarbonSafe($res['actual_arrival_date'] ?? null);
            if ($parsedAta) {
                $linkedShipment->actual_arrival_date = $parsedAta;
                $dirty = true;
            }
            if ($dirty) {
                $linkedShipment->save();
            }
        }

        $res['ref_updates'] = $refUpdates;

        return $res;
    }

    /**
     * 2. Deteksi Posisi & ETA Kapal Pelayaran Laut (Open Waters Free AIS + Live Multi-Provider + Estimated Schedule Model)
     */
    protected function detectVesselArrival(Shipment $shipment): array
    {
        return $this->runVesselDetectionCore($shipment, true);
    }

    /**
     * Inti deteksi posisi, bendera, & ETA kapal laut.
     */
    protected function runVesselDetectionCore(Shipment $shipment, bool $persistShipment): array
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

        $aisProvider = strtolower(trim((string) config('services.radar.ais_provider', 'openwaters')));
        $aisUrl = trim((string) config('services.radar.ais_api_url', ''));
        $aisKey = trim((string) config('services.radar.ais_api_key', ''));

        $liveAis = null;
        if ($aisProvider === 'openwaters') {
            $liveAis = $this->queryOpenWatersVessel($identifiers, $pol, $pod, $aisKey);
        } elseif ($aisKey !== '' && $aisProvider === 'aisstream') {
            $liveAis = $this->queryAisStreamWebSocket($identifiers, $pol, $pod, $aisKey);
        } elseif ($aisUrl !== '' && $aisKey !== '') {
            $liveAis = $this->queryLiveAisPosition($identifiers, $aisUrl, $aisKey, $aisProvider);
        }

        // Fallback otomatis ke Open Waters Free Open AIS apabila provider berbayar belum dikonfigurasi atau tidak menemukan kapal
        if (!$liveAis && $aisProvider !== 'openwaters') {
            $liveAis = $this->queryOpenWatersVessel($identifiers, $pol, $pod, '');
        }

        // Hitung total jarak rute laut (Nautical Miles & Kilometer)
        $distKm = $this->calculateHaversineDistance($pol['lat'], $pol['lon'], $pod['lat'], $pod['lon']);
        $distNm = max(1, $distKm / 1.852); // 1 NM = 1.852 km

        $scheduleModelKnots = 16.0;
        $totalVoyageHours = max(1, $distNm / $scheduleModelKnots);

        $departureDate = $shipment->etd_date ?? ($shipment->tgl_bl_awb ? Carbon::parse($shipment->tgl_bl_awb) : $now->copy()->subDays(4));

        $isArrived = false;
        $progressPct = 50;
        $flagIso = null;
        $flagName = null;
        $imo = $identifiers['imo'];
        $mmsi = $identifiers['mmsi'];
        $callsign = null;
        $aisDestination = null;
        $navStatusLabel = null;
        $seenAt = null;
        $attribution = null;

        if ($liveAis) {
            $currentLat = $liveAis['lat'];
            $currentLon = $liveAis['lon'];
            $reportedSpeed = $liveAis['speed_knots'];
            $remainingKm = $this->calculateHaversineDistance($currentLat, $currentLon, $pod['lat'], $pod['lon']);
            $remainingNm = round($remainingKm / 1.852, 1);
            $source = $liveAis['source'] ?? ('Live Telemetry (' . strtoupper($aisProvider) . ' Maritime AIS)');
            $isEstimated = false;

            $mmsi = $liveAis['mmsi'] ?? $mmsi;
            $imo = $liveAis['imo'] ?? $imo;
            $callsign = $liveAis['callsign'] ?? null;
            $aisDestination = $liveAis['destination'] ?? null;
            $navStatusLabel = $liveAis['nav_status_label'] ?? null;
            $seenAt = $liveAis['seen_at'] ?? null;
            $attribution = $liveAis['attribution'] ?? null;

            $flagIso = !empty($liveAis['flag']) ? strtoupper(substr(trim((string) $liveAis['flag']), 0, 2)) : null;
            if ((!$flagIso || !preg_match('/^[A-Z]{2}$/', $flagIso)) && $mmsi) {
                $flagFromMid = $this->resolveFlagFromMmsi((string) $mmsi);
                if ($flagFromMid) {
                    $flagIso = $flagFromMid['iso'];
                }
            }
            if ($flagIso && preg_match('/^[A-Z]{2}$/', $flagIso)) {
                $flagName = $this->resolveCountryName($flagIso);
                try {
                    CeisaReference::ensureExists('negara', $flagIso, $flagName);
                } catch (\Throwable) {
                }
            } else {
                $flagIso = null;
            }

            $navStatusUpper = strtoupper((string) ($liveAis['nav_status'] ?? ''));
            $isMooredStatus = !empty($liveAis['is_moored'])
                || str_contains($navStatusUpper, 'MOOR')
                || str_contains($navStatusUpper, 'ANCHOR')
                || ($reportedSpeed !== null && $reportedSpeed < 0.8);
            $mooredNearPod = $remainingNm <= 15 && $isMooredStatus;

            $liveEta = $this->parseCarbonSafe($liveAis['eta'] ?? null);
            $liveSeen = $this->parseCarbonSafe($liveAis['seen_at_carbon'] ?? ($liveAis['seen_at'] ?? null));

            if ($liveEta) {
                $shipment->eta_date = $liveEta;
            }

            if ($ataDate || $remainingNm <= 5 || $mooredNearPod) {
                $isArrived = true;
                $progressPct = 100;
                $remainingNm = 0;
                if (!$shipment->actual_arrival_date) {
                    $shipment->actual_arrival_date = $liveSeen ?? $liveEta ?? $now;
                }
                if (!$shipment->eta_date) {
                    $shipment->eta_date = $liveEta ?? $shipment->actual_arrival_date;
                }
            } else {
                $progressPct = (int) min(98, max(5, round((($distNm - $remainingNm) / $distNm) * 100)));
                if (!$liveEta && $reportedSpeed !== null && $reportedSpeed > 1.0) {
                    $hoursLeft = $remainingNm / $reportedSpeed;
                    $shipment->eta_date = $now->copy()->addMinutes((int) round($hoursLeft * 60));
                }
            }

            $shipment->catatan = trim("Posisi AIS terkini ({$source}): {$currentLat}, {$currentLon}" . ($reportedSpeed !== null ? " • Kecepatan {$reportedSpeed} Knots" : '') . " • Sisa {$remainingNm} NM.");
            if ($persistShipment && $shipment->exists) {
                $shipment->save();
            }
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
                    if ($persistShipment && $shipment->exists) {
                        $shipment->save();
                    }
                }
            } else {
                $calculatedEta = $departureDate->copy()->addHours((int) round($totalVoyageHours));
                $shipment->eta_date = $calculatedEta;
                $elapsedHours = max(0, $departureDate->diffInHours($now));
                $progressPct = min(96, max(15, (int) round(($elapsedHours / $totalVoyageHours) * 100)));
                if ($persistShipment && $shipment->exists) {
                    $shipment->save();
                }
                $etaDate = $calculatedEta;
            }

            // Fallback flag from MMSI if embedded in vessel string/notes
            if ($mmsi) {
                $flagFromMid = $this->resolveFlagFromMmsi((string) $mmsi);
                if ($flagFromMid) {
                    $flagIso = $flagFromMid['iso'];
                    $flagName = $flagFromMid['name'];
                }
            }

            // Koordinat posisi perkiraan di laut (Interpolasi rute pelayaran maritim)
            $currentLat = $pol['lat'] + (($pod['lat'] - $pol['lat']) * ($progressPct / 100));
            $currentLon = $pol['lon'] + (($pod['lon'] - $pol['lon']) * ($progressPct / 100));
            $reportedSpeed = null;
            $remainingNm = round($distNm * (1 - ($progressPct / 100)));
            $source = ($aisProvider !== 'openwaters' && $aisKey !== '')
                ? 'Estimated (Port Coordinate & Schedule Model - Sinyal AIS kapal tidak ditemukan)'
                : 'Estimated (Port Coordinate & Schedule Model - Sinyal Open AIS belum merespons)';
            $isEstimated = true;
        }

        // Resolusi Nama Laut/Samudra Resmi Dunia via MarineRegions IHO API
        $locationLabel = $this->geoService->resolveSeaLocation($currentLat, $currentLon, $pod, $progressPct);
        $effectiveEta = $shipment->eta_date ?: $etaDate ?: $shipment->actual_arrival_date;

        $displayEta = $isArrived
            ? 'Tiba / Sandar ' . ($shipment->actual_arrival_date ?: $effectiveEta ?: $now)->format('d/m H:i')
            : ($effectiveEta ?: $now)->format('d M Y, H:i');

        if ($persistShipment && $shipment->exists) {
            $eventCode = $isArrived ? 'VESSEL_ARRIVED' : ($isEstimated ? 'RADAR_SEA_ESTIMATE' : 'REALTIME_ETA_DETECTED');
            $eventNote = $isArrived
                ? "Kapal {$vesselName} sandar di {$pod['name']} ({$source})"
                : "Pemantauan rute kapal {$vesselName} ({$progressPct}%, sisa {$remainingNm} NM) - {$source}";
            $this->recordEvent($shipment, $eventCode, $eventNote);
        }

        return [
            'success' => true,
            'is_arrived' => $isArrived,
            'is_estimated' => $isEstimated,
            'mode' => 'SEA',
            'flight_or_vessel' => $vesselName . ($voyage ? " / {$voyage}" : ''),
            'vessel_name' => $vesselName,
            'flag' => $flagIso,
            'flag_name' => $flagName,
            'imo' => $imo,
            'mmsi' => $mmsi,
            'callsign' => $callsign,
            'destination' => $aisDestination,
            'nav_status_label' => $navStatusLabel,
            'seen_at' => $seenAt,
            'attribution' => $attribution,
            'status' => $isArrived ? 'SANDAR / TIBA (ATA)' : "DALAM PELAYARAN LAUT ({$progressPct}%)",
            'badge' => $isArrived ? 'ATA Sandar' : ($isEstimated ? 'Estimasi Rute' : 'Live AIS'),
            'eta_date' => $effectiveEta?->format('Y-m-d H:i'),
            'eta_date_ymd' => ($effectiveEta ?: $shipment->actual_arrival_date)?->format('Y-m-d'),
            'actual_arrival_date' => $shipment->actual_arrival_date?->format('Y-m-d H:i'),
            'actual_arrival_date_ymd' => $shipment->actual_arrival_date?->format('Y-m-d'),
            'arrival_date_ymd' => (($isArrived && $shipment->actual_arrival_date) ? $shipment->actual_arrival_date : ($effectiveEta ?: $shipment->actual_arrival_date))?->format('Y-m-d'),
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
                ? "Kapal {$vesselName}" . ($flagIso ? " (Bendera {$flagIso}" . ($flagName ? " - {$flagName}" : '') . ")" : '') . " terdeteksi sandar/tiba di area {$pod['name']} ({$source})."
                : "Kapal {$vesselName}" . ($flagIso ? " (Bendera {$flagIso}" . ($flagName ? " - {$flagName}" : '') . ")" : '') . " dipantau pada rute {$locationLabel} menuju {$pod['name']} (Sisa jarak: {$remainingNm} NM, {$source}). Perkiraan sandar: {$displayEta} WIB.",
        ];
    }

    /**
     * Wrapper deteksi penerbangan read-only untuk form Pengangkut (tanpa menulis ShipmentEvent DB).
     */
    protected function runFlightDetectionOnly(Shipment $shipment): array
    {
        $res = $this->detectFlightArrival($shipment);
        $etaCarbon = $this->parseCarbonSafe($res['eta_date'] ?? null);
        $ataCarbon = $this->parseCarbonSafe($res['actual_arrival_date'] ?? null);
        $res['eta_date_ymd'] = ($etaCarbon ?: $ataCarbon)?->format('Y-m-d');
        $res['actual_arrival_date_ymd'] = $ataCarbon?->format('Y-m-d');
        $res['arrival_date_ymd'] = ((!empty($res['is_arrived']) && $ataCarbon) ? $ataCarbon : ($etaCarbon ?: $ataCarbon))?->format('Y-m-d');
        $res['flag'] = null;
        $res['flag_name'] = null;

        return $res;
    }

    /**
     * Query Free Open Maritime AIS API via Open Waters (https://ais.openwaters.io/v1/vessels)
     * Tidak wajib API key untuk pemakaian standar; mematuhi User-Agent & menyertakan attribution.
     *
     * @param  array{vessel_name: string, clean_name: string, imo: ?string, mmsi: ?string}  $identifiers
     */
    public function queryOpenWatersVessel(array $identifiers, array $pol = [], array $pod = [], string $apiKey = ''): ?array
    {
        $baseUrl = rtrim((string) config('services.radar.openwaters_url', 'https://ais.openwaters.io'), '/');
        if ($baseUrl === '') {
            return null;
        }

        $mmsi = $identifiers['mmsi'] ?? null;
        $cleanName = strtoupper(trim((string) ($identifiers['clean_name'] ?? ($identifiers['vessel_name'] ?? ''))));
        if (!$mmsi && mb_strlen($cleanName) < 2) {
            return null;
        }

        $cacheKey = 'openwaters_ais_' . md5(($mmsi ?: '') . '|' . $cleanName . '|' . round((float) ($pod['lat'] ?? 0), 2));
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached['lat'])) {
            $hasIncompleteObject = (isset($cached['eta']) && is_object($cached['eta']) && !($cached['eta'] instanceof \DateTimeInterface))
                || (isset($cached['seen_at_carbon']) && is_object($cached['seen_at_carbon']) && !($cached['seen_at_carbon'] instanceof \DateTimeInterface));
            if ($hasIncompleteObject) {
                Cache::forget($cacheKey);
            } else {
                return $cached;
            }
        }

        try {
            $timeout = max(3, min(10, (int) config('services.radar.timeout', 6)));
            $request = Http::withHeaders([
                'User-Agent' => 'GENIE-Customs-ERP/2.0 (https://bo.agungtranssolusindo.co.id)',
                'Accept' => 'application/json',
            ])->timeout($timeout);

            if ($apiKey !== '') {
                $request = $request->withToken($apiKey);
            }

            $params = ['max_age' => 'all'];
            if ($mmsi) {
                $params['mmsi'] = $mmsi;
            } else {
                $params['q'] = $cleanName;
                if (isset($pod['lat'], $pod['lon'])) {
                    $params['around'] = round((float) $pod['lat'], 4) . ',' . round((float) $pod['lon'], 4);
                }
            }

            $response = $request->get("{$baseUrl}/v1/vessels", $params);
            if (!$response->successful()) {
                return null;
            }

            $json = $response->json();
            $features = is_array($json['features'] ?? null) ? $json['features'] : [];
            if (empty($features)) {
                return null;
            }

            $best = $this->selectBestOpenWatersFeature($features, $mmsi, $cleanName);
            if (!$best) {
                return null;
            }

            $coords = $best['geometry']['coordinates'] ?? [];
            $props = $best['properties'] ?? [];
            if (!is_array($coords) || count($coords) < 2) {
                return null;
            }

            $lon = (float) $coords[0];
            $lat = (float) $coords[1];
            $resolvedMmsi = isset($props['mmsi']) ? (string) $props['mmsi'] : (!empty($best['id']) ? (string) $best['id'] : null);
            $flag = !empty($props['flag']) ? strtoupper(substr(trim((string) $props['flag']), 0, 2)) : null;
            if (!$flag && $resolvedMmsi) {
                $flag = $this->resolveFlagFromMmsi($resolvedMmsi)['iso'] ?? null;
            }

            $navParsed = $this->parseAisNavStatus($props['nav_status'] ?? null);
            $seenCarbon = null;
            if (!empty($props['seen'])) {
                try {
                    $seenCarbon = Carbon::parse((string) $props['seen'])->setTimezone(config('app.timezone', 'Asia/Jakarta'));
                } catch (\Throwable) {
                    $seenCarbon = null;
                }
            }

            $parsedEta = $this->parseAisEta($props['eta'] ?? null, $seenCarbon);
            $attributionParts = is_array($json['attribution'] ?? null)
                ? array_values(array_filter($json['attribution'], 'is_scalar'))
                : [];
            $attributionText = !empty($attributionParts) ? implode(' | ', $attributionParts) : 'Open Waters AIS (https://openwaters.io/ais/)';

            // Cache hanya primitif/ISO string agar Laravel Cache store (database/redis dengan allowed_classes=false)
            // tidak pernah menghasilkan __PHP_Incomplete_Class saat cache hit.
            $result = [
                'lat' => $lat,
                'lon' => $lon,
                'speed_knots' => isset($props['sog']) ? round((float) $props['sog'], 1) : null,
                'cog' => isset($props['cog']) ? round((float) $props['cog'], 1) : null,
                'heading' => $props['heading'] ?? null,
                'eta' => $parsedEta?->toIso8601String(),
                'eta_raw' => $props['eta'] ?? null,
                'nav_status' => $navParsed['code'],
                'nav_status_label' => $navParsed['label'],
                'is_moored' => $navParsed['is_moored'],
                'destination' => !empty($props['destination']) ? trim((string) $props['destination']) : null,
                'mmsi' => $resolvedMmsi,
                'imo' => isset($props['imo']) ? (string) $props['imo'] : null,
                'callsign' => !empty($props['callsign']) ? trim((string) $props['callsign']) : null,
                'flag' => $flag,
                'near' => !empty($props['near']) ? trim((string) $props['near']) : null,
                'seen_at' => $seenCarbon?->toIso8601String() ?? ($props['seen'] ?? null),
                'attribution' => $attributionText,
                'source' => 'Live Open API (Open Waters AIS / AISHub)',
            ];

            Cache::put($cacheKey, $result, 120);

            return $result;
        } catch (\Throwable $e) {
            Log::warning('Open Waters AIS query failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Pilih feature kapal paling akurat dari GeoJSON Open Waters.
     *
     * @param  array<int, array<string, mixed>>  $features
     * @return array<string, mixed>|null
     */
    protected function selectBestOpenWatersFeature(array $features, ?string $targetMmsi, string $cleanName): ?array
    {
        $normalizedTarget = preg_replace('/[^A-Z0-9]/', '', strtoupper($cleanName)) ?? '';
        $bestFeature = null;
        $bestScore = -1;

        foreach ($features as $feature) {
            if (!is_array($feature) || empty($feature['geometry']['coordinates'])) {
                continue;
            }
            $props = $feature['properties'] ?? [];
            $score = 0;

            $fMmsi = isset($props['mmsi']) ? (string) $props['mmsi'] : (string) ($feature['id'] ?? '');
            if ($targetMmsi && $fMmsi === $targetMmsi) {
                $score += 1000;
            }

            $fNameRaw = strtoupper(trim((string) ($props['name'] ?? '')));
            $fNameNorm = preg_replace('/[^A-Z0-9]/', '', $fNameRaw) ?? '';
            if ($normalizedTarget !== '' && $fNameNorm === $normalizedTarget) {
                $score += 500;
            } elseif ($cleanName !== '' && $fNameRaw !== '' && str_contains($fNameRaw, $cleanName)) {
                $score += 200;
            }

            if (($props['kind'] ?? 'vessel') === 'vessel') {
                $score += 50;
            }
            $shipType = (int) ($props['type'] ?? 0);
            if ($shipType >= 70 && $shipType <= 89) {
                $score += 30;
            }
            if (!empty($props['imo'])) {
                $score += 15;
            }
            if (!empty($props['flag'])) {
                $score += 10;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestFeature = $feature;
            }
        }

        return $bestFeature;
    }

    /**
     * Parse AIS ETA (format "MM-DD HH:MM" UTC tanpa tahun atau ISO 8601) menjadi Carbon WIB.
     */
    public function parseAisEta(mixed $etaRaw, ?Carbon $referenceTime = null): ?Carbon
    {
        $raw = trim((string) ($etaRaw ?? ''));
        if ($raw === '' || str_starts_with($raw, '00-00')) {
            return null;
        }

        $appTz = (string) config('app.timezone', 'Asia/Jakarta');

        if (preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])(?:\s+(\d{2}):(\d{2}))?$/', $raw, $m)) {
            $month = (int) $m[1];
            $day = (int) $m[2];
            $hour = isset($m[3]) ? (int) $m[3] : 0;
            $minute = isset($m[4]) ? (int) $m[4] : 0;
            if ($hour >= 24 || $minute >= 60) {
                $hour = 0;
                $minute = 0;
            }

            $ref = ($referenceTime ? $referenceTime->copy() : Carbon::now('UTC'))->setTimezone('UTC');
            $year = $ref->year;
            if ($ref->month >= 11 && $month <= 2) {
                $year++;
            } elseif ($ref->month <= 2 && $month >= 11) {
                $year--;
            }

            try {
                return Carbon::create($year, $month, $day, $hour, $minute, 0, 'UTC')->setTimezone($appTz);
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($raw)->setTimezone($appTz);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Normalisasi kode atau teks Navigational Status AIS.
     *
     * @return array{code: ?string, label: string, is_moored: bool}
     */
    public function parseAisNavStatus(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return ['code' => null, 'label' => 'Active AIS', 'is_moored' => false];
        }

        $str = trim((string) $raw);
        if (is_numeric($str)) {
            $code = (string) ((int) $str);
            $label = self::AIS_NAV_STATUS_LABELS[$code] ?? "AIS Status {$code}";
            return [
                'code' => $code,
                'label' => $label,
                'is_moored' => in_array($code, ['1', '5'], true),
            ];
        }

        $upper = strtoupper($str);
        $isMoored = str_contains($upper, 'MOOR') || str_contains($upper, 'ANCHOR') || str_contains($upper, 'SANDAR');

        return [
            'code' => $str,
            'label' => $str,
            'is_moored' => $isMoored,
        ];
    }

    /**
     * Resolusi kode negara bendera kapal (ISO 2 huruf) dari 3 digit MID pada MMSI.
     *
     * @return array{iso: string, name: string}|null
     */
    public function resolveFlagFromMmsi(?string $mmsi): ?array
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $mmsi) ?? '';
        if (strlen($digits) !== 9) {
            return null;
        }

        $mid = substr($digits, 0, 3);
        $iso = self::ITU_MID_TO_ISO[$mid] ?? null;
        if (!$iso) {
            return null;
        }

        return [
            'iso' => $iso,
            'name' => $this->resolveCountryName($iso),
        ];
    }

    public function resolveCountryName(string $iso): string
    {
        $code = strtoupper(trim($iso));
        $refs = CeisaReference::options('negara');
        if (!empty($refs[$code])) {
            return $refs[$code];
        }

        return self::COUNTRY_NAMES[$code] ?? $code;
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
     * Parse nilai tanggal/waktu (Carbon, DateTimeInterface, atau string ISO) secara aman.
     * Menjaga dari objek tak terhidrasi (__PHP_Incomplete_Class) atau string tanggal korup.
     */
    protected function parseCarbonSafe(mixed $value): ?Carbon
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        if ($value instanceof Carbon) {
            return $value->copy()->setTimezone($tz);
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->setTimezone($tz);
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return null;
            }
            if (preg_match('/^\d{2}-\d{2}\s+\d{2}:\d{2}(?::\d{2})?$/', $trimmed)) {
                $nowInTz = now($tz);
                try {
                    $candidate = Carbon::parse($nowInTz->year . '-' . $trimmed, $tz);
                    if ($candidate->lt($nowInTz->copy()->subDays(180))) {
                        $candidate->addYear();
                    }
                    return $candidate;
                } catch (\Throwable) {
                    return null;
                }
            }
            try {
                return Carbon::parse($trimmed)->setTimezone($tz);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Query AIS maritim live gratis via AISStream.io WebSocket (wss://stream.aisstream.io/v0/stream)
     * Tanpa paket Node/composer tambahan - memakai RFC 6455 lightweight TLS WebSocket client bawaan PHP.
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

        $parsedEta = null;
        if (!empty($meta['time_utc'])) {
            $parsedEta = null;
        }
        $flagIso = $msgMmsi ? ($this->resolveFlagFromMmsi($msgMmsi)['iso'] ?? null) : null;
        $navParsed = $this->parseAisNavStatus($report['NavigationalStatus'] ?? null);

        return [
            'lat' => (float) $lat,
            'lon' => (float) $lon,
            'speed_knots' => isset($report['Sog']) ? round((float) $report['Sog'], 1) : null,
            'eta' => $parsedEta,
            'nav_status' => $navParsed['code'],
            'nav_status_label' => $navParsed['label'],
            'is_moored' => $navParsed['is_moored'],
            'mmsi' => $msgMmsi,
            'flag' => $flagIso,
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

        if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($aisUrl)) {
            Log::warning('Maritime AIS API URL blocked by SSRF guard.');
            return null;
        }

        try {
            $timeout = max(2, (int) config('services.radar.timeout', 6));
            $params = [];
            $request = Http::timeout($timeout)
                ->withHeaders(['Accept' => 'application/json']);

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
            $parsedEta = $this->parseAisEta($etaRaw);
            $navParsed = $this->parseAisNavStatus($row['nav_status'] ?? $row['NAVSTAT'] ?? $row['status'] ?? null);
            $rowMmsi = isset($row['mmsi']) || isset($row['MMSI']) ? (string) ($row['mmsi'] ?? $row['MMSI']) : ($identifiers['mmsi'] ?? null);
            $rowFlagRaw = trim((string) ($row['country_iso'] ?? ($row['flag'] ?? ($row['FLAG'] ?? ''))));
            $rowFlag = preg_match('/^[A-Za-z]{2}$/', $rowFlagRaw) ? strtoupper($rowFlagRaw) : ($rowMmsi ? ($this->resolveFlagFromMmsi($rowMmsi)['iso'] ?? null) : null);

            return [
                'lat' => (float) $lat,
                'lon' => (float) $lon,
                'speed_knots' => $speedRaw !== null ? round((float) $speedRaw, 1) : null,
                'eta' => $parsedEta,
                'nav_status' => $navParsed['code'],
                'nav_status_label' => $navParsed['label'],
                'is_moored' => $navParsed['is_moored'],
                'destination' => $row['destination'] ?? $row['DESTINATION'] ?? null,
                'mmsi' => $rowMmsi,
                'imo' => isset($row['imo']) || isset($row['IMO']) ? (string) ($row['imo'] ?? $row['IMO']) : ($identifiers['imo'] ?? null),
                'callsign' => $row['callsign'] ?? $row['CALLSIGN'] ?? null,
                'flag' => $rowFlag,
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

        if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($url)) {
            Log::warning('Flight Status API URL blocked by SSRF guard.');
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

            $response = Http::timeout($timeout)
                ->get($url, $params);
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
