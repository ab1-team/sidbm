import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

function artifactPath(projectName: string): string {
    fs.mkdirSync('/artifacts', { recursive: true });
    return path.join('/artifacts', projectName === 'mobile' ? 'mobile.png' : 'desktop.png');
}

test('Neraca balance dan CALK menampilkan alokasi laba 2.1.04.* serta breakdown desa setelah tutup buku', async ({ page }, testInfo) => {
    // Neraca: aset = kewajiban + ekuitas, akun 2.1.04 tampil dengan saldo sesuai input.
    const neracaResponse = await page.goto('/laporan/neraca');
    expect(neracaResponse?.status()).toBe(200);

    await expect(page.locator('body')).toContainText('NERACA');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Aset' })).toContainText('3,500.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Kewajiban' })).toContainText('1,350.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Ekuitas' })).toContainText('2,150.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Liabilitas + Ekuitas' }).last()).toContainText('3,500.00');
    const barisAlokasiNeraca = page.locator('tr').filter({ hasText: '2.1.04.' });
    await expect(barisAlokasiNeraca).toHaveCount(1);
    await expect(barisAlokasiNeraca).toContainText('1,350.00');

    // CALK: tidak ada selisih, angka alokasi laba dan breakdown desa sama dengan input.
    const calkResponse = await page.goto('/laporan/calk');
    expect(calkResponse?.status()).toBe(200);

    await expect(page.locator('body')).toContainText('CATATAN ATAS LAPORAN KEUANGAN');
    await expect(page.locator('body')).not.toContainText('Ada selisih antara Jumlah Aset dan Jumlah Liabilitas + Ekuitas');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Aset' })).toContainText('3,500.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Kewajiban' })).toContainText('1,350.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Ekuitas' })).toContainText('2,150.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Liabilitas + Ekuitas' }).last()).toContainText('3,500.00');

    const akunAlokasi: Array<[string, string]> = [
        ['2.1.04.01', '150.00'],
        ['2.1.04.02', '500.00'],
        ['2.1.04.03', '300.00'],
        ['2.1.04.05', '250.00'],
        ['2.1.04.06', '150.00'],
        ['2.1.04.07', '0.00'],
    ];
    for (const [kode, nominal] of akunAlokasi) {
        const rows = page.locator('tr').filter({ hasText: kode });
        await expect(rows).toHaveCount(2);
        await expect(rows.first()).toContainText(nominal);
    }

    // Bagian Alokasi Laba Usaha pada CALK.
    await expect(page.locator('body')).toContainText('Alokasi Laba Usaha Tahun 2025');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah Alokasi Laba' })).toContainText('1,350.00');
    await expect(page.locator('tr').filter({ hasText: 'Penambahan Modal DBM' })).toContainText('2,000.00');
    await expect(page.locator('tr').filter({ hasText: 'Penambahan Investasi Usaha' })).toContainText('100.00');
    await expect(page.locator('tr').filter({ hasText: 'Pendirian Unit Usaha' })).toContainText('50.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah LABA DITAHAN' })).toContainText('2,150.00');
    await expect(page.locator('tr').filter({ hasText: 'Total Alokasi Laba Usaha' })).toContainText('3,500.00');

    // Breakdown per desa untuk Utang Laba Bagian Desa.
    const desaAlokasi: Array<[string, string]> = [
        ['Tembelanggunung', '200.00'],
        ['Pamutuh', '300.00'],
    ];
    for (const [nama, nominal] of desaAlokasi) {
        const rows = page.locator('tr').filter({ hasText: nama });
        await expect(rows.first()).toContainText(nominal);
        const bagianDesa = rows.filter({ hasText: 'Desa ' + nama });
        await expect(bagianDesa).toContainText(nominal);
    }

    await page.screenshot({ path: artifactPath(testInfo.project.name), fullPage: true });
});
