<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

class CustomsManageBc30Tool extends AbstractCustomsDeclarationTool
{
    public function getName(): string
    {
        return 'customs_manage_bc30';
    }

    public function getDescription(): string
    {
        return 'Kelola penuh semua data PEB (BC 3.0 Ekspor) melalui MCP: list/search, get detail lengkap (entitas, PKB kesiapanBarang, Bank DHE, pengangkut, kemasan, kontainer, dokumen, barang, pungutan, riwayat versi), create draft (JSON, Shipment, atau base64/raw_text Tanpa-AI/Auto-AI), edit/update menyeluruh, tambah/ubah/hapus produk per seri (upsert_item/remove_item), pencocokan HS Code <-> Produk (match_hs_codes), validasi skema, submit ke CEISA 4.0, sync status/NPE, reopen, clone, dan delete draft.';
    }

    protected function getJenisDokumen(): string
    {
        return '30';
    }

    protected function getDeclarationTypeCode(): string
    {
        return 'BC30';
    }

    protected function getDocumentTitle(): string
    {
        return 'PEB (BC 3.0)';
    }
}
