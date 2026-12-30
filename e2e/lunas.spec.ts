import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

function lunasArtifactPath(projectName: string): string {
    fs.mkdirSync('/artifacts', { recursive: true });
    return path.join('/artifacts', projectName === 'mobile' ? 'lunas-mobile.png' : 'lunas-desktop.png');
}

test('Validasi Lunas menampilkan pesan error jelas saat server HTTP 500', async ({ page }, testInfo) => {
    await page.goto('/lunas/419?scenario=error');

    await page.locator('.checkbox label').click();
    const tombol = page.locator('#TombolLunaskan');
    await expect(tombol).toBeEnabled();
    await tombol.click();

    await expect(page.locator('.swal2-title')).toHaveText('Peringatan');
    await page.locator('.swal2-confirm').click();

    const judul = page.locator('.swal2-title');
    await expect(judul).toHaveText('Gagal');
    const pesan = page.locator('.swal2-html-container');
    await expect(pesan).toContainText('HTTP 500');
    await expect(pesan).toContainText('Validasi pelunasan gagal disimpan');

    await page.screenshot({ path: lunasArtifactPath(testInfo.project.name), fullPage: true });
});

test('Validasi Lunas menampilkan pesan sesi berakhir saat HTTP 419', async ({ page }) => {
    await page.goto('/lunas/419?scenario=expired');
    await page.locator('.checkbox label').click();
    await page.locator('#TombolLunaskan').click();
    await page.locator('.swal2-confirm').click();

    await expect(page.locator('.swal2-title')).toHaveText('Gagal');
    await expect(page.locator('.swal2-html-container')).toContainText('HTTP 419');
});

test('Validasi Lunas sukses mengirim _method=PUT status=L lalu redirect /perguliran', async ({ page }) => {
    await page.goto('/lunas/419?scenario=success');
    await page.locator('.checkbox label').click();
    await page.locator('#TombolLunaskan').click();

    await expect(page.locator('.swal2-title')).toHaveText('Peringatan');
    await page.locator('.swal2-confirm').click();

    await expect(page.locator('.swal2-title')).toHaveText('Berhasil');
    await expect(page.locator('.swal2-html-container')).toContainText('Validasi Pelunasan Piutang Kelompok');
    await page.locator('.swal2-confirm').click();

    await expect(page).toHaveURL(/\/perguliran$/);
    await expect(page.locator('h1')).toHaveText('Tahapan Perguliran');
});
