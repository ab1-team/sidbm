// Local fixture server for the shipped /lunas Blade fragment.
// It reads resources/views/perguliran/partials/lunas.blade.php at runtime and
// serves the real form/button/script markup so Playwright exercises shipped code.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');
const BLADE = path.join(ROOT, 'resources/views/perguliran/partials/lunas.blade.php');
const ALOKASI_RENDERER = path.join(__dirname, 'render-alokasi-laba.php');
const NERACA_CALK_RENDERER = path.join(__dirname, 'render-neraca-calk.php');
const TUTUP_BUKU_RENDERER = path.join(__dirname, 'render-tutup-buku.php');
const SWEETALERT = path.join(ROOT, 'public/assets/js/plugins/sweetalert.min.js');
const JQUERY_SHIM = path.join(__dirname, 'jquery-shim.js');
const PORT = Number(process.env.FIXTURE_PORT || 4317);
const KELOMPOK = 'Kelompok Paguyuban Pedagang Kecil Suradadi';
const LOAN_ID = '419';

function extractShippedMarkup(token) {
    const blade = fs.readFileSync(BLADE, 'utf8');

    const scriptMatch = blade.match(/@section\('script'\)[\s\S]*?<script>([\s\S]*?)<\/script>[\s\S]*?@endsection/);
    if (!scriptMatch) throw new Error('Script section not found in lunas.blade.php');
    const script = scriptMatch[1]
        .replace(/\{\{\s*\$perguliran->kelompok->nama_kelompok\s*\}\}/g, KELOMPOK)
        .replace(/\{\{\s*\$perguliran->id\s*\}\}/g, LOAN_ID);

    const formMatch = blade.match(/<form action="\/perguliran\/\{\{\s*\$perguliran->id\s*\}\}"[\s\S]*?<\/form>/);
    if (!formMatch) throw new Error('FormPelunasan not found in lunas.blade.php');
    const form = formMatch[0]
        .replace(/\{\{\s*\$perguliran->id\s*\}\}/g, LOAN_ID)
        .replace(/@csrf/, `<input type="hidden" name="_token" value="${token}">`)
        .replace(/@method\('PUT'\)/, '<input type="hidden" name="_method" value="PUT">');

    const buttonMatch = blade.match(/<button[^>]*id="TombolLunaskan"[^>]*>[\s\S]*?<\/button>/);
    if (!buttonMatch) throw new Error('TombolLunaskan not found in lunas.blade.php');
    const button = buttonMatch[0];

    return { script, form, button, blade };
}

function renderPage(scenario) {
    const token = scenario === 'error' ? 'token-error'
        : scenario === 'expired' ? 'token-expired'
        : 'token-sukses';
    const { script, form, button } = extractShippedMarkup(token);

    return `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Detal Piutang Kelompok ${KELOMPOK}</title>
<style>
  :root { color-scheme: light; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4f6fb; color: #23272f; }
  .shell { max-width: 860px; margin: 28px auto; padding: 0 16px; }
  .page-title { font-size: 1.05rem; font-weight: 600; margin: 0 0 14px; color: #3d4656; }
  .card { background: #fff; border: 1px solid #e2e6ee; border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 24, 40, .05); }
  .card + .card { margin-top: 16px; }
  .card-body { padding: 18px 20px; }
  .card-body.p-2 { padding: 10px 16px; }
  h5 { margin: 0 0 8px; font-size: 1rem; font-weight: 600; line-height: 1.35; }
  p.mb-0 { margin: 0; display: flex; flex-wrap: wrap; gap: 6px; }
  .badge { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: .75rem; font-weight: 600; }
  .badge-success { background: #e3f6ea; color: #17693a; }
  .badge-primary { background: #e5edff; color: #1d4ed8; }
  .row { display: flex; gap: 18px; align-items: flex-start; margin: 12px 0 18px; flex-wrap: wrap; }
  .checkbox { flex: 1; min-width: 240px; }
  .checkbox label { display: block; font-size: .9rem; line-height: 1.55; cursor: pointer; }
  .d-none { display: none; }
  .actions { display: flex; justify-content: flex-end; gap: .5em; flex-wrap: wrap; }
  .btn { display: inline-flex; align-items: center; gap: 6px; border: 0; border-radius: 6px; padding: 8px 12px; font-size: .82rem; font-weight: 600; cursor: pointer; }
  .btn-danger { background: #d32f2f; color: #fff; }
  .btn-danger[disabled] { background: #e9a5a5; cursor: not-allowed; }
  .btn-warning { background: #f6c343; color: #3b2f00; }
  .btn-info { background: #2f8fd3; color: #fff; text-decoration: none; }
  .float-end { float: right; }
  .lunas-art { width: 84px; height: 84px; border-radius: 50%; background: #e8f4ea; color: #2e7d32; display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 700; }
  .small-note { font-size: .78rem; color: #667085; margin-top: 8px; }
</style>
</head>
<body>
<div class="shell">
  <p class="page-title">Detal Piutang Kelompok ${KELOMPOK} (Loan ID. ${LOAN_ID})</p>
  <div class="card">
    <div class="card-body">
      <h5>Kelompok ${KELOMPOK} Loan ID. ${LOAN_ID} (SPP)</h5>
      <p class="mb-0">
        <span class="badge badge-success">KEL-001</span>
        <span class="badge badge-success">Dusun Krajan</span>
        <span class="badge badge-success">Desa Sukamaju</span>
      </p>
    </div>
  </div>
  <div class="card" style="margin-top:16px">
    <div class="card-body">
      <p style="margin-top:0;font-size:.9rem">Dengan mempertimbangkan Standar Operasional Prosedur (SOP) yang berlaku, dengan ini Saya selaku Kepala Kecamatan, menyatakan dengan sebenar-benarnya bahwa pinjaman kelompok ini telah lunas.</p>
      <div class="row">
        <div class="lunas-art" aria-hidden="true">&#10003;</div>
        <div class="checkbox">
          <input id="checkboxLunaskan" type="checkbox" class="d-none">
          <label for="checkboxLunaskan">Pinjaman tersebut diatas telah kami nyatakan LUNAS dan Surat Perjanjian Kredit (SPK) nomor 419/SPK/2026 tanggal 01 Januari 2026 dinyatakan selesai beserta seluruh hak dan kewajibannya.</label>
        </div>
      </div>
      <div class="actions">
        <button class="btn btn-warning" type="button"><i class="fa fa-print"></i> Cetak Keterangan Pelunasan</button>
        ${button}
      </div>
      <div class="small-note">Centang pernyataan di atas untuk mengaktifkan tombol Validasi Lunas.</div>
    </div>
  </div>
  ${form}
  <div class="card">
    <div class="card-body p-2">
      <a href="/perguliran?status=L" class="btn btn-info float-end">Kembali</a>
    </div>
  </div>
</div>
<script src="/jquery-shim.js"></script>
<script src="/assets/js/plugins/sweetalert.min.js"></script>
<script>
${script}
</script>
</body>
</html>`;
}


function prepareTutupBukuPage(html) {
    let formScript = '';
    const scriptTags = html.match(/<script\b[^>]*>[\s\S]*?<\/script>/gi) || [];
    for (const tag of scriptTags) {
        if (tag.includes('hitungAlokasiLaba')) {
            formScript = tag.replace(/^<script[^>]*>/i, '').replace(/<\/script>\s*$/i, '');
            break;
        }
    }
    let out = html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '');
    out = out.replace(/<link\b[^>]*href="(?:https?:)?\/\/[^"]*"[^>]*>/gi, '');
    out = out.replace(/<link\b[^>]*href="http:\/\/localhost[^"]*"[^>]*>/gi, '');
    const injection = `<script src="/jquery-shim.js"></script>\n<script>\n${formScript}\n</script>\n</body>`;
    return out.includes('</body>') ? out.replace('</body>', injection) : out + injection;
}

function send(res, status, body, type = 'application/json; charset=utf-8') {
    res.writeHead(status, { 'Content-Type': type, 'Cache-Control': 'no-store' });
    res.end(body);
}

function parseBody(req) {
    return new Promise((resolve) => {
        let data = '';
        req.on('data', (chunk) => { data += chunk; });
        req.on('end', () => {
            const params = new URLSearchParams(data);
            resolve(Object.fromEntries(params.entries()));
        });
    });
}

const server = http.createServer(async (req, res) => {
    const url = new URL(req.url, `http://127.0.0.1:${PORT}`);

    if (url.pathname === '/health') return send(res, 200, 'ok', 'text/plain');

    if (url.pathname.startsWith('/assets/')) {
        const rel = url.pathname.replace(/^\/+/, '');
        const assetsRoot = path.join(ROOT, 'public', 'assets') + path.sep;
        const file = path.resolve(ROOT, 'public', rel);
        if (file.startsWith(assetsRoot) && fs.existsSync(file) && fs.statSync(file).isFile()) {
            const types = {
                '.css': 'text/css; charset=utf-8',
                '.js': 'application/javascript; charset=utf-8',
                '.png': 'image/png',
                '.jpg': 'image/jpeg',
                '.jpeg': 'image/jpeg',
                '.svg': 'image/svg+xml',
                '.woff': 'font/woff',
                '.woff2': 'font/woff2',
                '.ttf': 'font/ttf',
                '.eot': 'application/vnd.ms-fontobject',
            };
            return send(res, 200, fs.readFileSync(file), types[path.extname(file).toLowerCase()] || 'application/octet-stream');
        }
        return send(res, 404, 'Not found', 'text/plain');
    }
    if (url.pathname === '/jquery-shim.js') {
        return send(res, 200, fs.readFileSync(JQUERY_SHIM, 'utf8'), 'application/javascript; charset=utf-8');
    }
    if (url.pathname === '/assets/js/plugins/sweetalert.min.js') {
        return send(res, 200, fs.readFileSync(SWEETALERT, 'utf8'), 'application/javascript; charset=utf-8');
    }
    if (url.pathname.startsWith('/lunas/')) {
        return send(res, 200, renderPage(url.searchParams.get('scenario') || 'success'), 'text/html; charset=utf-8');
    }
    if (url.pathname === '/laporan/alokasi-laba') {
        try {
            const html = execFileSync('php', [ALOKASI_RENDERER], {
                cwd: ROOT,
                maxBuffer: 10 * 1024 * 1024,
                stdio: ['ignore', 'pipe', 'pipe'],
            }).toString('utf8');
            return send(res, 200, html, 'text/html; charset=utf-8');
        } catch (error) {
            const detail = (error.stderr ? error.stderr.toString('utf8') : String(error)).slice(0, 2000);
            console.error('Alokasi laba render failed:', detail);
            return send(res, 500, `Alokasi laba render failed: ${detail}`, 'text/plain; charset=utf-8');
        }
    }
    if (url.pathname === '/laporan/calk' || url.pathname === '/laporan/neraca') {
        try {
            const mode = url.pathname.endsWith('/neraca') ? 'neraca' : 'calk';
            const html = execFileSync('php', [NERACA_CALK_RENDERER, mode], {
                cwd: ROOT,
                maxBuffer: 20 * 1024 * 1024,
                stdio: ['ignore', 'pipe', 'pipe'],
            }).toString('utf8');
            return send(res, 200, html, 'text/html; charset=utf-8');
        } catch (error) {
            const detail = (error.stderr ? error.stderr.toString('utf8') : String(error)).slice(0, 2000);
            console.error('Neraca/CALK render failed:', detail);
            return send(res, 500, `Neraca/CALK render failed: ${detail}`, 'text/plain; charset=utf-8');
        }
    }
    if (url.pathname === '/transaksi/tutup-buku' || url.pathname === '/transaksi/tutup_buku') {
        try {
            const html = execFileSync('php', [TUTUP_BUKU_RENDERER], {
                cwd: ROOT,
                maxBuffer: 20 * 1024 * 1024,
                stdio: ['ignore', 'pipe', 'pipe'],
            }).toString('utf8');
            return send(res, 200, prepareTutupBukuPage(html), 'text/html; charset=utf-8');
        } catch (error) {
            const detail = (error.stderr ? error.stderr.toString('utf8') : String(error)).slice(0, 2000);
            console.error('Tutup buku render failed:', detail);
            return send(res, 500, `Tutup buku render failed: ${detail}`, 'text/plain; charset=utf-8');
        }
    }
    if (url.pathname === '/perguliran' && req.method === 'GET') {
        return send(res, 200, `<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Tahapan Perguliran</title></head><body><h1>Tahapan Perguliran</h1><p>Daftar pinjaman</p></body></html>`, 'text/html; charset=utf-8');
    }
    if (url.pathname === '/perguliran/419' && req.method === 'POST') {
        const body = await parseBody(req);
        if (body._method !== 'PUT' || body.status !== 'L') {
            return send(res, 422, JSON.stringify({ msg: 'Parameter update tidak lengkap.' }));
        }
        if (body._token === 'token-error') {
            return send(res, 500, '<!DOCTYPE html><html><head><title>Server Error</title></head><body><h1>500 | Server Error</h1></body></html>', 'text/html; charset=utf-8');
        }
        if (body._token === 'token-expired') {
            return send(res, 419, '<!DOCTYPE html><html><head><title>Page Expired</title></head><body><h1>419 | Page Expired</h1></body></html>', 'text/html; charset=utf-8');
        }
        return send(res, 202, JSON.stringify({
            msg: `Validasi Pelunasan Piutang Kelompok ${KELOMPOK} berhasil.`,
            id: Number(LOAN_ID),
        }));
    }

    return send(res, 404, 'Not found', 'text/plain');
});

server.listen(PORT, '127.0.0.1', () => {
    console.log(`Fixture server listening on http://127.0.0.1:${PORT}`);
});
