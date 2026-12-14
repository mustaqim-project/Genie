<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

class CustomsManageBc20Tool extends AbstractCustomsDeclarationTool
{
    public function getName(): string
    {
        return 'customs_manage_bc20';
    }

    public function getDescription(): string
    {
        return 'Kelola data lokal PIB (BC 2.0 Impor) melalui MCP: list/search, get detail lengkap (entitas, pengangkut, kemasan, kontainer, dokumen, barang, pungutan, riwayat versi), create draft (JSON, Shipment, atau base64/raw_text Tanpa-AI/Auto-AI), edit/update menyeluruh, tambah/ubah/hapus produk per seri (upsert_item/remove_item), pencocokan HS Code <-> Produk (match_hs_codes), validasi skema lokal, sync status/SPPB, reopen, clone, dan delete draft. Kirim/submit data ke CEISA 4.0 via MCP dinonaktifkan dan wajib dilakukan manual di web GENIE.';
    }

    protected function getJenisDokumen(): string
    {
        return '20';
    }

    protected function getDeclarationTypeCode(): string
    {
        return 'BC20';
    }

    protected function getDocumentTitle(): string
    {
        return 'PIB (BC 2.0)';
    }
}
