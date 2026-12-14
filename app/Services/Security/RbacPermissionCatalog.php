<?php

declare(strict_types=1);

namespace App\Services\Security;

class RbacPermissionCatalog
{
    /**
     * 12 Role standar COOCA / GENIE ERP.
     *
     * @return array<int, array{code: string, name: string, description: string}>
     */
    public static function roles(): array
    {
        return [
            ['code' => 'R-ADM', 'name' => 'Admin Sistem', 'description' => 'Master data, hak akses, konfigurasi SLA dan integrasi'],
            ['code' => 'R-OWN', 'name' => 'Pimpinan (Owner)', 'description' => 'Dashboard eksekutif, KPI, laporan semua tim, approval strategis'],
            ['code' => 'R-AM', 'name' => 'Account Manager', 'description' => 'Komunikasi klien; memantau seluruh shipment kliennya'],
            ['code' => 'R-DOC', 'name' => 'Staff Dokumen', 'description' => 'Kelola dokumen, verifikasi HS, susun dokumen pabean BC 2.0 & BC 3.0'],
            ['code' => 'R-DOC-SPV', 'name' => 'Supervisor Dokumen', 'description' => 'Approve dokumen pabean sebelum kirim ke CEISA 4.0'],
            ['code' => 'R-DO', 'name' => 'Staff Delivery Order', 'description' => 'Pelayaran, invoice pelayaran, penebusan DO'],
            ['code' => 'R-TRF', 'name' => 'Staff Traffic', 'description' => 'Kedatangan, jalur, hold, notul, gate out, vendor kirim'],
            ['code' => 'R-FLD', 'name' => 'Staff Lapangan', 'description' => 'Pemeriksaan fisik (behandle) dan urusan lapangan di TPS pelabuhan'],
            ['code' => 'R-MGR', 'name' => 'Manager Tim', 'description' => 'Approve operasional, eskalasi hold/SLA, KPI timnya'],
            ['code' => 'R-FIN', 'name' => 'Finance', 'description' => 'Pembayaran billing pabean, invoice pelayaran, penagihan invoice klien'],
            ['code' => 'R-HR', 'name' => 'HR', 'description' => 'Karyawan, kontrak PKWT/PKWTT, absensi GPS/wajah, cuti, payroll'],
            ['code' => 'R-CS', 'name' => 'Customer Service', 'description' => 'Inbox percakapan WhatsApp Omnichannel dan pipeline'],
        ];
    }

    /**
     * Seluruh permission granular (menu sidebar, CRUD, dan fungsi/tombol controller).
     *
     * @return array<int, array{code: string, name: string, module: string}>
     */
    public static function permissions(): array
    {
        return [
            // Dashboard & Umum
            ['code' => 'dashboard.view', 'name' => 'Melihat Dashboard', 'module' => 'Dashboard'],
            ['code' => 'dashboard.financial', 'name' => 'Melihat Metrik Finansial Dashboard', 'module' => 'Dashboard'],
            ['code' => 'report.view', 'name' => 'Melihat Laporan 4 Divisi & KPI Alur', 'module' => 'Laporan & KPI'],
            ['code' => 'report.export', 'name' => 'Export Laporan Divisi & KPI', 'module' => 'Laporan & KPI'],
            ['code' => 'calendar.view', 'name' => 'Melihat Kalender & Export ICS', 'module' => 'Kalender & Proyek'],
            ['code' => 'calendar.manage', 'name' => 'Mengelola Event & Sinkronisasi Google Calendar', 'module' => 'Kalender & Proyek'],

            // Proyek & Approval Center
            ['code' => 'project.view', 'name' => 'Melihat Proyek & Tugas Operasional', 'module' => 'Proyek & Tugas'],
            ['code' => 'project.create', 'name' => 'Membuat Proyek & Tugas Baru', 'module' => 'Proyek & Tugas'],
            ['code' => 'project.edit', 'name' => 'Mengubah Status Proyek', 'module' => 'Proyek & Tugas'],
            ['code' => 'project.manage', 'name' => 'Mengelola Penuh Proyek & Delegasi Tugas', 'module' => 'Proyek & Tugas'],
            ['code' => 'approval.view', 'name' => 'Melihat Pusat Persetujuan Terpadu', 'module' => 'Approval Center'],
            ['code' => 'approval.manage', 'name' => 'Memproses & Delegasi Persetujuan Terpadu', 'module' => 'Approval Center'],

            // Email Center
            ['code' => 'email.view', 'name' => 'Melihat & Membaca Email Center', 'module' => 'Email Center'],
            ['code' => 'email.send', 'name' => 'Mengirim, Membalas & Kelola Draft Email', 'module' => 'Email Center'],
            ['code' => 'email.manage', 'name' => 'Mengelola Akun Email IMAP/SMTP & Automasi', 'module' => 'Email Center'],

            // Core Bisnis - Document
            ['code' => 'document.view', 'name' => 'Melihat Dokumen Pabean & Proyek', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.create', 'name' => 'Membuat Dokumen PIB/PEB', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.edit', 'name' => 'Mengedit Dokumen Pabean (Draft)', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.edit_after_ceisa', 'name' => 'Mengedit Dokumen Pabean Pasca-CEISA', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.delete', 'name' => 'Menghapus Draft Dokumen Pabean', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.approve', 'name' => 'Menyetujui Dokumen Pabean', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.verify', 'name' => 'Memverifikasi Berkas Dokumen (OCR Split)', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.submit', 'name' => 'Mengirim Dokumen ke CEISA 4.0', 'module' => 'Core Bisnis - Document'],
            ['code' => 'ceisa.submit', 'name' => 'Mengirim Dokumen ke CEISA 4.0 (API)', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.export', 'name' => 'Export JSON & Cetak PDF PIB/PEB/Billing', 'module' => 'Core Bisnis - Document'],
            ['code' => 'ceisa.config', 'name' => 'Mengelola Referensi CEISA & Sinkronisasi HS/BTKI', 'module' => 'Core Bisnis - Document'],
            ['code' => 'workflow.rollback_stage', 'name' => 'Membuka & Mengembalikan Pos Alur Sebelumnya', 'module' => 'Core Bisnis - Document'],

            // Core Bisnis - DO
            ['code' => 'do.view', 'name' => 'Melihat Data Delivery Order', 'module' => 'Core Bisnis - DO'],
            ['code' => 'do.manage', 'name' => 'Mengelola DO & Pelayaran', 'module' => 'Core Bisnis - DO'],
            ['code' => 'do.process', 'name' => 'Memproses Penebusan DO Pelayaran', 'module' => 'Core Bisnis - DO'],
            ['code' => 'do.release', 'name' => 'Validasi Rilis DO & SP2', 'module' => 'Core Bisnis - DO'],

            // Core Bisnis - Traffic
            ['code' => 'traffic.view', 'name' => 'Melihat Data Traffic & Pelabuhan', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.manage', 'name' => 'Mengelola Gate Out & Vendor Trucking', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.process', 'name' => 'Memproses Surat Jalan & Jadwal Pengiriman', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.behandle', 'name' => 'Eksekusi Pemeriksaan Lapangan (Behandle)', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.gateout', 'name' => 'Perekaman Gate Out TPS & Bukti Serah Terima (POD)', 'module' => 'Core Bisnis - Traffic'],

            // HRM
            ['code' => 'hrm.portal', 'name' => 'Akses Absen & Portal Karyawan (ESS)', 'module' => 'HRM'],
            ['code' => 'hrm.view', 'name' => 'Melihat Data Karyawan & Absensi', 'module' => 'HRM'],
            ['code' => 'hrm.manage', 'name' => 'Mengelola Penuh HRM (Full Access)', 'module' => 'HRM'],
            ['code' => 'hrm.employee.create', 'name' => 'Menambah & Import Data Pegawai', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.employee.edit', 'name' => 'Mengubah Data & Mode Absensi Pegawai', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.employee.delete', 'name' => 'Menghapus Data Pegawai', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.employee.export', 'name' => 'Export Data Pegawai, Absensi & Template', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.attendance.manage', 'name' => 'Mengelola Lokasi GPS, Shift & Jadwal Kerja', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.leave.approve', 'name' => 'Menyetujui/Menolak Cuti, Lembur, Koreksi & Kasbon', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.ops.manage', 'name' => 'Mengelola Kontrak PKWT, Libur, Saldo Cuti & Exit', 'module' => 'HRM - Pegawai & Ops'],
            ['code' => 'hrm.payroll.create', 'name' => 'Membuat & Generate Batch Payroll', 'module' => 'HRM - Payroll'],
            ['code' => 'hrm.payroll.approve', 'name' => 'Menyetujui Batch Payroll (SoD)', 'module' => 'HRM - Payroll'],
            ['code' => 'hrm.payroll.disburse', 'name' => 'Mencairkan Payroll & Jurnal Otomatis', 'module' => 'HRM - Payroll'],
            ['code' => 'hrm.payroll.export', 'name' => 'Export Payroll Excel/Bank CSV & Cetak Slip/1721-A1', 'module' => 'HRM - Payroll'],

            // Master Aset
            ['code' => 'asset.view', 'name' => 'Melihat Master Aset & Kategori', 'module' => 'Master Aset'],
            ['code' => 'asset.create', 'name' => 'Menambah Data Aset & Kategori', 'module' => 'Master Aset'],
            ['code' => 'asset.edit', 'name' => 'Mengedit, Assign & Return Aset', 'module' => 'Master Aset'],
            ['code' => 'asset.delete', 'name' => 'Menghapus Data Aset & Kategori', 'module' => 'Master Aset'],
            ['code' => 'asset.export', 'name' => 'Export Laporan Inventaris Aset', 'module' => 'Master Aset'],

            // CRM & Omnichannel
            ['code' => 'crm.view', 'name' => 'Melihat CRM, Klien & Kotak Masuk', 'module' => 'CRM'],
            ['code' => 'crm.manage', 'name' => 'Mengelola Penuh CRM & Omnichannel (Full Access)', 'module' => 'CRM'],
            ['code' => 'crm.deal', 'name' => 'Menyetujui Diskon Penawaran & Konversi ke SO', 'module' => 'CRM'],
            ['code' => 'crm.client.create', 'name' => 'Menambah Klien, PIC, Gudang & Dokumen Legal', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.client.edit', 'name' => 'Mengedit Klien, PIC, Gudang & Status', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.client.delete', 'name' => 'Menghapus Klien, PIC & Gudang', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.client.export', 'name' => 'Export Data Master Klien', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.quotation.create', 'name' => 'Membuat Penawaran Harga (Quotation)', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.quotation.edit', 'name' => 'Mengedit, Kirim Email & Konversi Penawaran', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.quotation.delete', 'name' => 'Menghapus Penawaran Harga', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.visit.manage', 'name' => 'Check-In/Out Kunjungan & Target Sales', 'module' => 'CRM - Klien & Sales'],
            ['code' => 'crm.inbox.manage', 'name' => 'Membalas Inbox, Broadcast WA & Kelola Medsos', 'module' => 'CRM - Omnichannel'],

            // Master Vendor
            ['code' => 'vendor.view', 'name' => 'Melihat Master Vendor & Tarif', 'module' => 'Master Vendor'],
            ['code' => 'vendor.create', 'name' => 'Menambah Vendor & Tarif Baru', 'module' => 'Master Vendor'],
            ['code' => 'vendor.edit', 'name' => 'Mengedit Vendor, Status & Tarif', 'module' => 'Master Vendor'],
            ['code' => 'vendor.delete', 'name' => 'Menghapus Vendor & Tarif', 'module' => 'Master Vendor'],
            ['code' => 'vendor.export', 'name' => 'Export Data Master Vendor', 'module' => 'Master Vendor'],

            // Finance
            ['code' => 'finance.view', 'name' => 'Melihat Tagihan & Pembayaran', 'module' => 'Finance'],
            ['code' => 'finance.manage', 'name' => 'Mengelola Penuh Keuangan (Full Access)', 'module' => 'Finance'],
            ['code' => 'finance.invoice', 'name' => 'Mengelola Invoice Klien (Akses Invoice)', 'module' => 'Finance'],
            ['code' => 'finance.invoice.create', 'name' => 'Membuat Invoice Klien Baru', 'module' => 'Finance - Granular'],
            ['code' => 'finance.invoice.edit', 'name' => 'Mengedit, Publish, Revisi & Kirim Invoice', 'module' => 'Finance - Granular'],
            ['code' => 'finance.invoice.void', 'name' => 'Membatalkan (Void) Invoice Klien', 'module' => 'Finance - Granular'],
            ['code' => 'finance.pay', 'name' => 'Mencatat Pelunasan & Pembayaran Billing', 'module' => 'Finance'],
            ['code' => 'finance.bill', 'name' => 'Mengelola Tagihan Vendor Pelayaran & Ekspedisi', 'module' => 'Finance'],
            ['code' => 'finance.ap_approve', 'name' => 'Menyetujui Tagihan Hutang Vendor (AP Approval)', 'module' => 'Finance'],
            ['code' => 'finance.deposit.manage', 'name' => 'Mengelola Deposit Klien (Tambah/Potong/Refund)', 'module' => 'Finance - Granular'],
            ['code' => 'finance.cash_bank.manage', 'name' => 'Mengelola Rekening Kas/Bank, Mutasi & Rekonsiliasi', 'module' => 'Finance - Granular'],
            ['code' => 'finance.export', 'name' => 'Export Laporan Keuangan, PnL & Rekonsiliasi', 'module' => 'Finance - Granular'],
            ['code' => 'cost_item.manage', 'name' => 'Mengelola Master Komponen Biaya', 'module' => 'Finance - Granular'],

            // Pajak & Coretax
            ['code' => 'tax.view', 'name' => 'Melihat Pelaporan Pajak & Coretax', 'module' => 'Pajak & Coretax'],
            ['code' => 'tax.manage', 'name' => 'Mengelola Aturan Pajak, Kurs & e-Faktur Project', 'module' => 'Pajak & Coretax'],
            ['code' => 'tax.export', 'name' => 'Export e-Faktur CSV & XML Coretax', 'module' => 'Pajak & Coretax'],

            // Accounting
            ['code' => 'accounting.view', 'name' => 'Melihat Laporan Laba Rugi, Neraca & GL', 'module' => 'Accounting'],
            ['code' => 'accounting.manage', 'name' => 'Mengelola Penuh Akuntansi (Full Access)', 'module' => 'Accounting'],
            ['code' => 'accounting.journal.manage', 'name' => 'Membuat, Membalik & Sinkronisasi Jurnal', 'module' => 'Accounting - Granular'],
            ['code' => 'accounting.period.manage', 'name' => 'Menutup & Membuka Periode Akuntansi', 'module' => 'Accounting - Granular'],
            ['code' => 'accounting.coa.manage', 'name' => 'Mengelola Master Akun (COA)', 'module' => 'Accounting - Granular'],
            ['code' => 'accounting.governance.manage', 'name' => 'Mengelola Depresiasi, Revaluasi, Akta & RKAP', 'module' => 'Accounting - Granular'],
            ['code' => 'accounting.export', 'name' => 'Export Buku Besar, Neraca Saldo & Arus Kas', 'module' => 'Accounting - Granular'],

            // AI Agent
            ['code' => 'ai.view', 'name' => 'Melihat Laporan Proaktif AI & Asisten HS', 'module' => 'AI Agent'],
            ['code' => 'ai.approve', 'name' => 'Menyetujui Usulan Aksi AI Agent & Token MCP', 'module' => 'AI Agent'],

            // Setting
            ['code' => 'setting.view', 'name' => 'Melihat Pengaturan Sistem', 'module' => 'Setting'],
            ['code' => 'setting.manage', 'name' => 'Mengelola Penuh Pengaturan & RBAC (Full Access)', 'module' => 'Setting'],
            ['code' => 'setting.user.manage', 'name' => 'Mengelola Pengguna (Buat/Edit/Reset/Nonaktifkan/Hapus)', 'module' => 'Setting - Granular'],
            ['code' => 'setting.role.manage', 'name' => 'Mengelola Peran (Role) & Matriks Izin RBAC', 'module' => 'Setting - Granular'],
            ['code' => 'setting.template.view', 'name' => 'Melihat & Preview Template Surat', 'module' => 'Setting - Granular'],
            ['code' => 'setting.template.manage', 'name' => 'Membuat, Edit & Hapus Template Surat', 'module' => 'Setting - Granular'],
            ['code' => 'setting.recycle_bin.manage', 'name' => 'Mengakses & Memulihkan Data Recycle Bin', 'module' => 'Setting - Granular'],
            ['code' => 'setting.error_log.view', 'name' => 'Melihat Error Log & Diagnostik', 'module' => 'Setting - Granular'],
            ['code' => 'setting.error_log.manage', 'name' => 'Download & Hapus Error Log', 'module' => 'Setting - Granular'],
            ['code' => 'setting.system.configure', 'name' => 'Mengelola Konfigurasi Sistem, WA, CEISA, Sesi & Backup', 'module' => 'Setting - Granular'],
        ];
    }

    /**
     * Baseline mapping permission untuk masing-masing role standar.
     *
     * @param  array<int, string>  $allPermissionCodes
     * @return array<string, array<int, string>>
     */
    public static function rolePermissionMatrix(array $allPermissionCodes): array
    {
        return [
            'R-ADM' => $allPermissionCodes,
            'R-OWN' => $allPermissionCodes,
            'R-DOC' => [
                'dashboard.view', 'document.view', 'document.create', 'document.edit',
                'document.verify', 'document.export', 'hrm.portal', 'project.view',
                'project.create', 'approval.view', 'calendar.view', 'email.view', 'email.send',
            ],
            'R-DOC-SPV' => [
                'dashboard.view', 'document.view', 'document.create', 'document.edit',
                'document.edit_after_ceisa', 'document.delete', 'document.approve',
                'document.verify', 'document.submit', 'ceisa.submit', 'document.export',
                'ceisa.config', 'workflow.rollback_stage', 'hrm.portal', 'project.view',
                'project.create', 'project.edit', 'project.manage', 'approval.view',
                'approval.manage', 'report.view', 'calendar.view', 'calendar.manage',
                'email.view', 'email.send',
            ],
            'R-DO' => [
                'dashboard.view', 'do.view', 'do.manage', 'do.process', 'do.release',
                'vendor.view', 'vendor.create', 'vendor.edit', 'vendor.export',
                'hrm.portal', 'project.view', 'approval.view', 'calendar.view',
                'email.view', 'email.send', 'report.view',
            ],
            'R-TRF' => [
                'dashboard.view', 'traffic.view', 'traffic.manage', 'traffic.process',
                'traffic.gateout', 'vendor.view', 'vendor.create', 'vendor.edit',
                'vendor.export', 'hrm.portal', 'project.view', 'approval.view',
                'calendar.view', 'email.view', 'email.send',
            ],
            'R-FLD' => [
                'traffic.view', 'traffic.behandle', 'traffic.gateout', 'hrm.portal',
            ],
            'R-FIN' => [
                'dashboard.view', 'dashboard.financial', 'finance.view', 'finance.manage',
                'finance.invoice', 'finance.invoice.create', 'finance.invoice.edit', 'finance.invoice.void',
                'finance.pay', 'finance.bill', 'finance.deposit.manage', 'finance.cash_bank.manage',
                'finance.export', 'cost_item.manage', 'tax.view', 'tax.manage', 'tax.export',
                'accounting.view', 'accounting.manage', 'accounting.journal.manage',
                'accounting.period.manage', 'accounting.coa.manage', 'accounting.governance.manage',
                'accounting.export', 'report.view', 'report.export', 'hrm.portal',
                'project.view', 'approval.view', 'approval.manage', 'calendar.view',
                'email.view', 'email.send',
            ],
            'R-HR' => [
                'dashboard.view', 'hrm.portal', 'hrm.view', 'hrm.manage',
                'hrm.employee.create', 'hrm.employee.edit', 'hrm.employee.delete', 'hrm.employee.export',
                'hrm.attendance.manage', 'hrm.leave.approve', 'hrm.ops.manage',
                'hrm.payroll.create', 'hrm.payroll.approve', 'hrm.payroll.disburse', 'hrm.payroll.export',
                'asset.view', 'asset.create', 'asset.edit', 'asset.delete', 'asset.export',
                'project.view', 'project.create', 'project.edit',
                'approval.view', 'approval.manage', 'calendar.view', 'calendar.manage',
                'email.view', 'email.send',
            ],
            'R-CS' => [
                'dashboard.view', 'crm.view', 'crm.manage',
                'crm.client.create', 'crm.client.edit', 'crm.client.export',
                'crm.quotation.create', 'crm.quotation.edit', 'crm.visit.manage', 'crm.inbox.manage',
                'vendor.view', 'hrm.portal', 'project.view', 'calendar.view', 'email.view', 'email.send',
            ],
            'R-AM' => [
                'dashboard.view', 'document.view', 'crm.view', 'crm.manage', 'crm.deal',
                'crm.client.create', 'crm.client.edit', 'crm.client.export',
                'crm.quotation.create', 'crm.quotation.edit', 'crm.visit.manage', 'crm.inbox.manage',
                'vendor.view', 'hrm.portal', 'project.view', 'approval.view',
                'calendar.view', 'email.view', 'email.send',
            ],
            'R-MGR' => [
                'dashboard.view', 'dashboard.financial', 'document.view', 'document.approve',
                'document.export', 'do.view', 'traffic.view', 'hrm.portal', 'hrm.view',
                'crm.view', 'finance.view', 'finance.export', 'accounting.view', 'accounting.export',
                'tax.view', 'tax.export', 'vendor.view', 'asset.view', 'ai.view',
                'report.view', 'report.export', 'project.view', 'project.create',
                'project.edit', 'project.manage', 'approval.view', 'approval.manage',
                'calendar.view', 'calendar.manage', 'email.view', 'email.send',
            ],
        ];
    }
}
