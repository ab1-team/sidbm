import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

function artifactPath(projectName: string): string {
    fs.mkdirSync('/artifacts', { recursive: true });
    return path.join('/artifacts', projectName === 'mobile' ? 'alokasi-laba-mobile.png' : 'alokasi-laba-desktop.png');
}

test('Laporan Alokasi Laba sama dengan input: akun 2.1.04.xx + breakdown desa Utang Laba Bagian Desa', async ({ page }, testInfo) => {
    const response = await page.goto('/laporan/alokasi-laba');
    expect(response?.status()).toBe(200);

    await expect(page.locator('body')).toContainText('ALOKASI PEMBAGIAN LABA USAHA');
    await expect(page.locator('body')).toContainText('Alokasi Laba Usaha');

    // Item Alokasi Laba Usaha (2.1.04.xx): nama dan nominal dari rekening + saldo kode akun.
    const alokasiFixtures: Array<[string, string]> = [
        ['Kegiatan sosial kemasyarakatan dan bantu RTM', 'Rp. 150.00'],
        ['Utang Laba Bagian Desa', 'Rp. 250.00'],
        ['Pelatihan masyarakat dan kelompok pemanfaat umum', 'Rp. 300.00'],
        ['Utang Laba untuk Peningkatan Kapasitas', 'Rp. 250.00'],
        ['Utang Laba untuk Dana Sosial', 'Rp. 150.00'],
    ];
    for (const [nama, nominal] of alokasiFixtures) {
        const row = page.locator('tr').filter({ hasText: nama });
        await expect(row).toHaveCount(1);
        await expect(row).toContainText(nominal);
    }

    // Breakdown per-desa untuk Utang Laba Bagian Desa dari alokasi_laba_desa + nama desa.
    const desaFixtures: Array<[string, string]> = [
        ['Tembelanggunung', 'Rp. 100.00'],
        ['Pamutuh', 'Rp. 150.00'],
    ];
    for (const [nama, nominal] of desaFixtures) {
        const row = page.locator('tr').filter({ hasText: nama });
        await expect(row).toHaveCount(1);
        await expect(row).toContainText(nominal);
    }

    // Tidak ada section Laba Bagian Desa dari 2.1.05.* maupun saldo desa lama.
    await expect(page.locator('body')).not.toContainText('Utang Jangka Pendek Lainnya');
    await expect(page.locator('body')).not.toContainText('Rp. 777.00');
    await expect(page.locator('body')).not.toContainText('9,999');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah' })).toHaveCount(2);

    const reportRows = await page.evaluate(() => {
        const tables = Array.from(document.querySelectorAll('main > table'));
        const report = tables[tables.length - 1] as HTMLTableElement;
        return Array.from(report.rows).map((row) => (row.textContent || '').replace(/\s+/g, ' ').trim());
    });

    const startAlokasi = reportRows.findIndex((text) => text.includes('Alokasi Laba Usaha'));
    const startDitahan = reportRows.findIndex((text, index) => index > startAlokasi && text.includes('LABA DITAHAN'));
    expect(startAlokasi).toBeGreaterThanOrEqual(0);
    expect(startDitahan).toBeGreaterThan(startAlokasi);

    const blokAlokasi = reportRows.slice(startAlokasi, startDitahan).filter((text) => text.length > 0);
    expect(blokAlokasi.join(' ')).toContain('Utang Laba Bagian Desa Rp. 250.00');
    expect(blokAlokasi.join(' ')).toContain('Tembelanggunung Rp. 100.00');
    expect(blokAlokasi.join(' ')).toContain('Pamutuh Rp. 150.00');

    // Perhitungan alokasi, laba ditahan, dan total tetap konsisten.
    const jumlahAlokasi = page.locator('tr').filter({ hasText: 'Jumlah' }).filter({ hasText: 'Rp. 1,100.00' });
    await expect(jumlahAlokasi).toHaveCount(1);
    const jumlahDitahan = page.locator('tr').filter({ hasText: 'Jumlah' }).filter({ hasText: 'Rp. 2,400.00' });
    await expect(jumlahDitahan).toHaveCount(1);
    await expect(page.locator('tr').filter({ hasText: 'Penambahan Modal DBM' })).toContainText('Rp. 2,200.00');
    await expect(page.locator('tr').filter({ hasText: 'Penambahan Investasi Usaha' })).toContainText('Rp. 150.00');
    await expect(page.locator('tr').filter({ hasText: 'Pendirian Unit Usaha' })).toContainText('Rp. 50.00');

    const totalRow = page.locator('table.p tr').filter({ hasText: 'Total Alokasi Laba Usaha' });
    await expect(totalRow).toContainText('Rp. 3,500.00');

    await page.screenshot({ path: artifactPath(testInfo.project.name), fullPage: true });
});
