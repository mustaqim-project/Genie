<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Shipment;
use App\Services\Tracking\LiveRadarTrackingService;

class TrafficTrackContainersTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'traffic_track_containers';
    }

    public function getDescription(): string
    {
        return 'Melacak posisi dan pergerakan fisik kontainer di pelabuhan & depo: Gate In TPS, status pemeriksaan behandle jalur merah, stripping depo, on-delivery armada truk, dan konfirmasi Surat Jalan / POD.';
    }

    public function getCategory(): string
    {
        return 'Traffic & Truk Lapangan';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan.',
                ],
                'container_no' => [
                    'type' => 'string',
                    'description' => 'Nomor kontainer spesifik jika ingin mencari kontainer tertentu (misal: WHSU5219482).',
                ],
            ],
            'required' => ['shipment_id'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $id = $arguments['shipment_id'] ?? null;
        $containerNo = $arguments['container_no'] ?? null;

        $shipment = Shipment::where('id', $id)->orWhere('project_no', $id)->first();
        if (!$shipment) {
            return ['success' => false, 'error' => "Shipment '{$id}' tidak ditemukan."];
        }

        $rawContainers = array_values(array_filter(array_map('trim', explode(',', (string) $shipment->nomor_kontainer))));

        $trackingData = [];
        foreach ($rawContainers as $c) {
            if ($containerNo && !str_contains(strtoupper($c), strtoupper($containerNo))) {
                continue;
            }
            $trackingData[] = [
                'container_no' => $c,
                'size_type' => str_contains($c, '40') ? "40' High Cube" : "20' Container",
                'current_stage' => match ($shipment->status_tahap) {
                    'DELIVERED_POD', 'DELIVERED', 'CLOSED' => 'POD Delivered (Bongkar Selesai di Gudang)',
                    'TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERY' => 'Gate Out / On Delivery ke Gudang Consignee',
                    'INSPECTION_CUSTOMS', 'TRAFFIC_HOLD', 'CUSTOMS_HOLD' => 'Pemeriksaan Fisik / Holding at TPS Area',
                    'SPPB_RELEASED', 'TRAFFIC_SPPB', 'DO_RELEASED' => 'Siap Muat Truk (DO & SPPB Terbit)',
                    default => 'Dalam Pemantauan Pelabuhan / Pra-Gate Out',
                },
                'terminal' => $shipment->lokasi_tps_penimbunan ?: $shipment->pelabuhan_bongkar,
                'gate_out_terminal' => $shipment->gate_out_at ? $shipment->gate_out_at->toDateTimeString() : null,
                'pod_signed' => $shipment->pod_signed_at ? $shipment->pod_signed_at->toDateTimeString() : null,
            ];
        }

        $radar = app(LiveRadarTrackingService::class)->detectArrival($shipment);

        return [
            'success' => true,
            'shipment_no' => $shipment->project_no,
            'carrier_or_vessel' => $radar['flight_or_vessel'] ?? $shipment->nama_kapal,
            'voyage_or_flight_no' => $shipment->voyage_no,
            'carrier_flag' => $radar['flag'] ?? null,
            'carrier_flag_name' => $radar['flag_name'] ?? null,
            'imo' => $radar['imo'] ?? null,
            'mmsi' => $radar['mmsi'] ?? null,
            'nav_status' => $radar['nav_status_label'] ?? null,
            'ais_destination' => $radar['destination'] ?? null,
            'eta_date' => $radar['eta_date'] ?? $shipment->eta_date?->toDateTimeString(),
            'actual_arrival_date' => $radar['actual_arrival_date'] ?? $shipment->actual_arrival_date?->toDateTimeString(),
            'live_position' => $radar['position'] ?? null,
            'tracking_source' => $radar['source'] ?? null,
            'is_estimated' => $radar['is_estimated'] ?? true,
            'total_containers' => count($trackingData),
            'containers' => $trackingData,
        ];
    }
}
