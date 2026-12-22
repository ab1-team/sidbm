<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\TenantResolver;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Throwable;

/**
 * Mencatat seluruh operasi INSERT/UPDATE/DELETE yang dijalankan PHP ke tabel
 * `activity_logs` (siapa, apa, kapan, dimana + relasi kecamatan_id).
 *
 * Dipanggil dari DB::listen(QueryExecuted) di AppServiceProvider::boot() agar
 * ikut menangkap mass update/insert/upsert dan raw DB::update/DB::statement
 * yang tidak melewati Eloquent model events.
 */
class ActivityLogRecorder
{
    /**
     * Guard re-entrancy: insert log memicu QueryExecuted lagi.
     */
    private static bool $busy = false;

    private array $logConnections = [];

    /**
     * Tabel infrastruktur / bukan data aplikasi yang tidak perlu dicatat.
     */
    private const SKIP_TABLES = [
        'activity_logs',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'migrations',
        'personal_access_tokens',
        'password_reset_tokens',
    ];

    /**
     * Pola identifier SQL (opsional schema.table, boleh dibungkus ` " [ ]).
     */
    private const IDENT = '(?:[`"\[]?[A-Za-z0-9_]+[`"\]]?\.)?[`"\[]?[A-Za-z0-9_]+[`"\]]?';

    public function handle(QueryExecuted $query): void
    {
        if (self::$busy) {
            return;
        }

        self::$busy = true;

        try {
            $this->record($query);
        } catch (Throwable $e) {
            // Pencatatan log tidak boleh menggagalkan operasi utama aplikasi.
        } finally {
            self::$busy = false;
        }
    }

    protected function record(QueryExecuted $query): void
    {
        $sql = ltrim((string) $query->sql);
        if ($sql === '') {
            return;
        }

        $aksi = $this->detectAction($sql);
        if ($aksi === null) {
            return;
        }

        $table = $this->parseTable($sql, $aksi);
        if ($table === null || $table === '') {
            return;
        }

        if (in_array(strtolower($table), self::SKIP_TABLES, true)) {
            return;
        }

        $bindings = is_array($query->bindings) ? array_values($query->bindings) : [];
        $metode = $this->detectMethod($sql, $aksi);
        $entitas = preg_replace('/_\d+$/', '', $table) ?: $table;
        $connectionName = $this->resolveConnectionName($query);

        $dataBaru = null;
        $kondisi = null;
        $recordId = null;

        if ($aksi === 'insert') {
            [$dataBaru, $recordId] = $this->parseInsert($sql, $bindings, $query);
        } elseif ($aksi === 'update') {
            [$dataBaru, $kondisi, $recordId] = $this->parseUpdate($sql, $bindings);
        } else {
            [$kondisi, $recordId] = $this->parseDelete($sql, $bindings);
        }

        $actor = $this->resolveActor();
        $place = $this->resolvePlace($actor);

        $row = [
            'kecamatan_id' => $place['kecamatan_id'],
            'wilayah_nama' => $this->limit($place['wilayah_nama'], 150),
            'aktor_id' => $actor['aktor_id'],
            'aktor_nama' => $this->limit($actor['aktor_nama'], 150),
            'aktor_username' => $this->limit($actor['aktor_username'], 100),
            'aktor_guard' => $this->limit($actor['aktor_guard'], 20),
            'aksi' => $aksi,
            'metode' => $this->limit($metode, 20),
            'tabel' => $this->limit($table, 100),
            'entitas' => $this->limit($entitas, 100),
            'record_id' => $recordId !== null ? $this->limit((string) $recordId, 100) : null,
            'data_lama' => null,
            'data_baru' => $this->encodeJson($dataBaru),
            'kondisi' => $this->encodeJson($kondisi),
            'ip_address' => $this->limit($place['ip_address'], 45),
            'user_agent' => $this->limit($place['user_agent'], 255),
            'method' => $this->limit($place['method'], 10),
            'route' => $this->limit($place['route'], 255),
            'url' => $this->limit($place['url'], 500),
            'koneksi' => $this->limit($connectionName, 50),
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $logTable = (new ActivityLog)->getTable();
        $this->logConnection($query)->table($logTable)->insert($row);
    }

    private function logConnection(QueryExecuted $query): Connection
    {
        $connection = $query->connection;
        $config = $connection->getConfig();
        $driver = $connection->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)
            || ($driver === 'sqlite' && ($config['database'] ?? ':memory:') === ':memory:')) {
            return $connection;
        }

        $name = $this->resolveConnectionName($query).'__activitylog';
        $pdo = $connection->getPdo();
        $previous = $this->logConnections[$name] ?? null;

        if ($previous === null || $previous['config'] !== $config || $previous['pdo'] !== $pdo) {
            DB::purge($name);
            config(["database.connections.{$name}" => $config]);
            $this->logConnections[$name] = ['config' => $config, 'pdo' => $pdo];
            if ($driver === 'sqlite') {
                DB::connection($name)->statement('PRAGMA busy_timeout = 0');
            }
        }

        return DB::connection($name);
    }

    // ---------------------------------------------------------------------
    // Parser SQL
    // ---------------------------------------------------------------------

    private function detectAction(string $sql): ?string
    {
        if (preg_match('/^insert\b/i', $sql)) {
            return 'insert';
        }
        if (preg_match('/^update\b/i', $sql)) {
            return 'update';
        }
        if (preg_match('/^delete\b/i', $sql)) {
            return 'delete';
        }

        return null;
    }

    private function detectMethod(string $sql, string $aksi): string
    {
        if ($aksi === 'insert') {
            if (preg_match('/\bon\s+duplicate\s+key\s+update\b/i', $sql)) {
                return 'upsert';
            }
            if (preg_match('/\bon\s+conflict\b.*\bdo\s+update\b/is', $sql)) {
                return 'upsert';
            }
        }

        return $aksi;
    }

    private function parseTable(string $sql, string $aksi): ?string
    {
        $ident = self::IDENT;

        $patterns = [
            'insert' => '/^insert\s+(?:or\s+\w+\s+)?(?:ignore\s+)?into\s+('.$ident.')/i',
            'update' => '/^update\s+(?:low_priority\s+|ignore\s+)*('.$ident.')/i',
            'delete' => '/^delete\s+(?:low_priority\s+|quick\s+|ignore\s+)*from\s+('.$ident.')/i',
        ];

        if (! preg_match($patterns[$aksi], $sql, $m)) {
            return null;
        }

        $raw = trim($m[1]);
        // Buang schema jika ada: `sidbm`.`anggota_301` -> `anggota_301`
        if (strpos($raw, '.') !== false) {
            $parts = explode('.', $raw);
            $raw = end($parts);
        }

        return trim($raw, "`\"[] \t\n\r");
    }

    /**
     * @return array{0: mixed, 1: ?string}
     */
    private function parseInsert(string $sql, array $bindings, QueryExecuted $query): array
    {
        $ident = self::IDENT;
        $columns = [];

        if (preg_match(
            '/^insert\s+(?:or\s+\w+\s+)?(?:ignore\s+)?into\s+'.$ident.'\s*(?:\(([^)]*)\))?\s*values\b/is',
            $sql,
            $m,
            PREG_OFFSET_CAPTURE
        )) {
            if (! empty($m[1][0])) {
                foreach ($this->splitTopLevel($m[1][0], ',') as $col) {
                    $col = $this->stripIdentifier($col);
                    if ($col !== '') {
                        $columns[] = $col;
                    }
                }
            }
            // Pencarian VALUES dimulai dari kata 'values' yang mengakhiri match.
            $searchFrom = max(0, $m[0][1] + strlen($m[0][0]) - strlen('values'));
        } else {
            $searchFrom = 0;
        }

        if (! preg_match('/\bvalues\b/i', $sql, $vm, PREG_OFFSET_CAPTURE, $searchFrom)) {
            // INSERT ... SELECT / tanpa VALUES: simpan binding apa adanya.
            $data = $bindings ? ['bindings' => $bindings] : null;
            $recordId = $this->lastInsertId($query);

            return [$data, $recordId];
        }

        $tail = substr($sql, $vm[0][1] + strlen($vm[0][0]));
        $rows = $this->parseValuesTuples($tail, $columns, $bindings);

        if ($rows === []) {
            $data = $bindings !== [] ? ['bindings' => $bindings] : null;

            return [$data, $this->lastInsertId($query)];
        }

        $first = $rows[0];
        $recordId = null;
        if (array_key_exists('id', $first) && $first['id'] !== null && $first['id'] !== '') {
            $recordId = (string) $first['id'];
        } else {
            $recordId = $this->lastInsertId($query);
        }

        if (count($rows) === 1) {
            $data = $columns === [] ? ['values' => array_values($first)] : $first;
        } else {
            $data = ['jumlah_baris' => count($rows), 'rows' => $rows];
        }

        return [$data, $recordId];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseValuesTuples(string $tail, array $columns, array $bindings): array
    {
        $rows = [];
        $len = strlen($tail);
        $i = 0;
        $cursor = 0;

        while ($i < $len && count($rows) < 100) {
            while ($i < $len && strpos(" \t\n\r\f\v", $tail[$i]) !== false) {
                $i++;
            }
            if ($i >= $len || $tail[$i] !== '(') {
                break;
            }

            $start = $i + 1;
            $depth = 1;
            $i++;

            while ($i < $len && $depth > 0) {
                $ch = $tail[$i];
                if ($ch === "'" || $ch === '"' || $ch === '`') {
                    $i = $this->skipQuoted($tail, $i);
                    continue;
                }
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
                $i++;
            }

            if ($depth !== 0) {
                break;
            }

            $tuple = substr($tail, $start, $i - $start);
            $i++; // lewati ')'

            $tokens = $this->splitTopLevel($tuple, ',');
            $row = [];

            foreach ($tokens as $idx => $token) {
                $token = trim($token);
                $col = $columns[$idx] ?? ('column_'.($idx + 1));

                if ($token === '?') {
                    $row[$col] = $bindings[$cursor] ?? null;
                    $cursor++;
                } elseif (preg_match('/^:[A-Za-z0-9_]+$/', $token)) {
                    $key = ltrim($token, ':');
                    $row[$col] = array_key_exists($key, $bindings) ? $bindings[$key] : $token;
                } else {
                    $row[$col] = $this->parseLiteral($token);
                }
            }

            $rows[] = $row;

            while ($i < $len && strpos(" \t\n\r\f\v", $tail[$i]) !== false) {
                $i++;
            }
            if ($i < $len && $tail[$i] === ',') {
                $i++;
                continue;
            }

            break;
        }

        return $rows;
    }

    /**
     * @return array{0: ?array, 1: ?array, 2: ?string}
     */
    private function parseUpdate(string $sql, array $bindings): array
    {
        $whereOffset = $this->whereOffset($sql);
        $wherePart = $whereOffset !== null ? trim(substr($sql, $whereOffset)) : null;

        $dataBaru = [];

        if (preg_match('/^update\s+(?:low_priority\s+|ignore\s+)*'.self::IDENT.'\s+set\s+/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            $setStart = $m[0][1] + strlen($m[0][0]);
            $setLength = $whereOffset !== null ? $whereOffset - $setStart : null;
            $setPart = trim(substr($sql, $setStart, $setLength));

            if ($setPart !== '') {
                $cursor = 0;
                foreach ($this->splitTopLevel($setPart, ',') as $item) {
                    $eq = $this->topLevelEqualsPos($item);
                    if ($eq === null) {
                        continue;
                    }
                    $col = $this->stripIdentifier(substr($item, 0, $eq));
                    if ($col === '') {
                        continue;
                    }
                    $expr = trim(substr($item, $eq + 1));
                    $dataBaru[$col] = $this->resolveExpression($expr, $bindings, $cursor);
                }
            }
        }

        $kondisi = $this->buildKondisi($sql, $whereOffset, $wherePart, $bindings);
        $recordId = ($whereOffset !== null && $wherePart !== null)
            ? $this->extractIdFromWhere($wherePart, $whereOffset, $sql, $bindings)
            : null;

        return [$dataBaru !== [] ? $dataBaru : null, $kondisi, $recordId];
    }

    /**
     * @return array{0: ?array, 1: ?string}
     */
    private function parseDelete(string $sql, array $bindings): array
    {
        $whereOffset = $this->whereOffset($sql);
        if ($whereOffset === null) {
            return [null, null];
        }

        $wherePart = trim(substr($sql, $whereOffset));
        $kondisi = $this->buildKondisi($sql, $whereOffset, $wherePart, $bindings);
        $recordId = $this->extractIdFromWhere($wherePart, $whereOffset, $sql, $bindings);

        return [$kondisi, $recordId];
    }

    private function resolveExpression(string $expr, array $bindings, int &$cursor)
    {
        $expr = trim($expr);
        $placeholders = substr_count($expr, '?');

        if ($placeholders === 0) {
            return $this->parseLiteral($expr);
        }

        if ($placeholders === 1 && $expr === '?') {
            $value = $bindings[$cursor] ?? null;
            $cursor++;

            return $value;
        }

        return preg_replace_callback('/\?/', function () use ($bindings, &$cursor) {
            $value = $bindings[$cursor] ?? null;
            $cursor++;

            return $this->stringifyBinding($value);
        }, $expr);
    }

    private function buildKondisi(string $sql, ?int $whereOffset, ?string $wherePart, array $bindings): ?array
    {
        if ($whereOffset === null || $wherePart === null || $wherePart === '') {
            return $bindings !== [] ? ['sql' => $this->limit($sql, 1000)] : null;
        }

        $before = substr_count(substr($sql, 0, $whereOffset), '?');
        $whereBindings = array_slice($bindings, $before);

        return [
            'where' => $this->limit($wherePart, 500),
            'bindings' => $whereBindings,
        ];
    }

    private function extractIdFromWhere(string $wherePart, int $whereAbsOffset, string $sql, array $bindings): ?string
    {
        $base = '/(?<![A-Za-z0-9_])(?:[`"]?[A-Za-z0-9_]+[`"]?\.[`"]?)?id[`"]?(?![A-Za-z0-9_])';

        // WHERE ... id = ? | 'literal' | 123
        if (preg_match(
            $base.'\s*=\s*(\?|\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.)*"|-?\d+)/i',
            $wherePart,
            $m,
            PREG_OFFSET_CAPTURE
        )) {
            $token = $m[1][0];
            $tokenOffset = $m[1][1];

            if ($token === '?') {
                $abs = $whereAbsOffset + $tokenOffset;
                $index = substr_count(substr($sql, 0, $abs), '?');

                return isset($bindings[$index]) ? (string) $bindings[$index] : null;
            }

            $value = $this->parseLiteral($token);

            return $value !== null && ! is_array($value) ? (string) $value : null;
        }

        // WHERE ... id IN (?, ?, ...)
        if (preg_match($base.'\s+in\s*\(([^)]*)\)/i', $wherePart, $m, PREG_OFFSET_CAPTURE)) {
            $inside = $m[1][0];
            $listStart = $whereAbsOffset + $m[1][1];
            $baseIndex = substr_count(substr($sql, 0, $listStart), '?');
            $qSeen = 0;
            $values = [];

            foreach ($this->splitTopLevel($inside, ',') as $token) {
                $token = trim($token);
                if ($token === '?') {
                    $value = $bindings[$baseIndex + $qSeen] ?? null;
                    $qSeen++;
                } else {
                    $value = $this->parseLiteral($token);
                }
                if ($value !== null && ! is_array($value)) {
                    $values[] = (string) $value;
                }
            }

            return $values !== [] ? implode(',', $values) : null;
        }

        return null;
    }

    private function whereOffset(string $sql): ?int
    {
        if (preg_match('/\bwhere\b/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            return $m[0][1];
        }

        return null;
    }

    private function parseLiteral(string $token)
    {
        $token = trim($token);

        if ($token === '') {
            return null;
        }
        if (strcasecmp($token, 'null') === 0) {
            return null;
        }
        if (strcasecmp($token, 'true') === 0) {
            return true;
        }
        if (strcasecmp($token, 'false') === 0) {
            return false;
        }
        if (preg_match('/^-?\d+$/', $token)) {
            return (int) $token;
        }
        if (preg_match('/^-?\d+\.\d+$/', $token)) {
            return (float) $token;
        }
        if (preg_match('/^\'(.*)\'$/s', $token, $m)) {
            return str_replace(["''", "\\'"], "'", $m[1]);
        }
        if (preg_match('/^"(.*)"$/s', $token, $m)) {
            return str_replace(['""', '\\"'], '"', $m[1]);
        }

        return $token;
    }

    private function lastInsertId(QueryExecuted $query): ?string
    {
        try {
            $connection = $query->connection;
            if ($connection && method_exists($connection, 'getPdo')) {
                $id = $connection->getPdo()->lastInsertId();
                if ($id !== false && $id !== null && $id !== '' && $id !== '0') {
                    return (string) $id;
                }
            }
        } catch (Throwable $e) {
            // abaikan
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Aktor & tempat
    // ---------------------------------------------------------------------

    /**
     * @return array{aktor_id: ?int, aktor_nama: ?string, aktor_username: ?string, aktor_guard: string, user: mixed}
     */
    private function resolveActor(): array
    {
        foreach (['web', 'sanctum', 'kab', 'master'] as $guard) {
            try {
                $user = Auth::guard($guard)->user();
            } catch (Throwable $e) {
                continue;
            }

            if (! $user) {
                continue;
            }

            $id = $user->id ?? $user->kd_kab ?? null;
            $username = $this->firstNonEmpty([
                $user->uname ?? null,
                $user->username ?? null,
                $user->nik ?? null,
            ]);

            if ($guard === 'kab') {
                $nama = $this->firstNonEmpty([
                    $user->nama_kab ?? null,
                    $username,
                    $id !== null ? 'Kabupaten #'.$id : null,
                ]);
            } else {
                $fullName = trim(((string) ($user->namadepan ?? '')).' '.((string) ($user->namabelakang ?? '')));
                $nama = $this->firstNonEmpty([
                    $fullName !== '' ? $fullName : null,
                    $user->nama ?? null,
                    $user->name ?? null,
                    $username,
                    $id !== null ? 'User #'.$id : null,
                ]);
            }

            return [
                'aktor_id' => ($id !== null && $id !== '') ? (int) $id : null,
                'aktor_nama' => $nama !== null ? (string) $nama : null,
                'aktor_username' => $username !== null ? (string) $username : null,
                'aktor_guard' => $guard,
                'user' => $user,
            ];
        }

        $guard = 'guest';
        try {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                $guard = 'system';
            }
        } catch (Throwable $e) {
            // biarkan guest
        }

        return [
            'aktor_id' => null,
            'aktor_nama' => null,
            'aktor_username' => null,
            'aktor_guard' => $guard,
            'user' => null,
        ];
    }

    /**
     * @return array{kecamatan_id: ?int, wilayah_nama: ?string, ip_address: ?string, user_agent: ?string, method: ?string, route: ?string, url: ?string}
     */
    private function resolvePlace(array $actor): array
    {
        $user = $actor['user'] ?? null;
        $guard = $actor['aktor_guard'] ?? 'guest';
        $isGlobalGuard = in_array($guard, ['kab', 'master'], true) || (bool) config('tenant.is_kab', false);

        $kecamatanId = null;
        $sessionLokasi = $this->safeSession('lokasi');
        $sessionNamaLembaga = $this->safeSession('nama_lembaga');

        if (! $isGlobalGuard) {
            if (is_object($user) && isset($user->lokasi) && is_numeric($user->lokasi) && (int) $user->lokasi > 0) {
                $kecamatanId = (int) $user->lokasi;
            } elseif ($sessionLokasi !== null && is_numeric($sessionLokasi) && (int) $sessionLokasi > 0) {
                $kecamatanId = (int) $sessionLokasi;
            } else {
                $suffix = config('tenant.suffix');
                if (is_string($suffix) && preg_match('/^_(\d+)$/', $suffix, $m)) {
                    if ($m[1] !== '1') {
                        $kecamatanId = (int) $m[1];
                    }
                }

                if ($kecamatanId === null) {
                    try {
                        $host = $this->requestHost();
                        if ($host !== null && $host !== '') {
                            $kecamatanId = TenantResolver::kecamatanIdForDomain($host);
                        }
                    } catch (Throwable $e) {
                        // abaikan
                    }
                }
            }
        }

        if ($guard === 'kab') {
            $wilayah = $this->firstNonEmpty([
                is_object($user) ? ($user->nama_kab ?? null) : null,
                $sessionNamaLembaga,
            ]);
        } else {
            $wilayah = $this->firstNonEmpty([
                $sessionNamaLembaga,
            ]);
        }

        $meta = $this->requestMeta();

        return [
            'kecamatan_id' => $kecamatanId,
            'wilayah_nama' => $wilayah,
            'ip_address' => $meta['ip_address'],
            'user_agent' => $meta['user_agent'],
            'method' => $meta['method'],
            'route' => $meta['route'],
            'url' => $meta['url'],
        ];
    }

    /**
     * @return array{ip_address: ?string, user_agent: ?string, method: ?string, route: ?string, url: ?string}
     */
    private function requestMeta(): array
    {
        $meta = [
            'ip_address' => null,
            'user_agent' => null,
            'method' => null,
            'route' => null,
            'url' => null,
        ];

        try {
            if (PHP_SAPI === 'cli' && ! app()->runningUnitTests()) {
                return $meta;
            }

            $request = request();
            if (! $request) {
                return $meta;
            }

            $meta['ip_address'] = $request->ip();
            $meta['user_agent'] = $request->userAgent();
            $meta['method'] = $request->method();

            $route = method_exists($request, 'route') ? $request->route() : null;
            $name = ($route && method_exists($route, 'getName')) ? $route->getName() : null;
            $meta['route'] = $name ?: (method_exists($request, 'path') ? $request->path() : null);
            $meta['url'] = method_exists($request, 'fullUrl') ? $request->fullUrl() : null;
        } catch (Throwable $e) {
            // console / tanpa request
        }

        return $meta;
    }

    private function requestHost(): ?string
    {
        try {
            $request = request();

            return $request && method_exists($request, 'getHost') ? $request->getHost() : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function safeSession(string $key)
    {
        try {
            return Session::get($key);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function resolveConnectionName(QueryExecuted $query): string
    {
        $name = $query->connectionName ?? null;

        if (! $name && isset($query->connection) && is_object($query->connection) && method_exists($query->connection, 'getName')) {
            try {
                $name = $query->connection->getName();
            } catch (Throwable $e) {
                $name = null;
            }
        }

        if (! is_string($name) || $name === '') {
            $name = (string) (config('database.default') ?: 'mysql');
        }

        return $name;
    }

    // ---------------------------------------------------------------------
    // Normalisasi / redaksi / util
    // ---------------------------------------------------------------------

    private function encodeJson($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = $this->sanitize($value);
        if ($clean === null || $clean === []) {
            return null;
        }

        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? null : $json;
    }

    private function sanitize($value)
    {
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && $this->isSensitiveKey($key)) {
                    $result[$key] = $item === null ? null : '[REDACTED]';
                } else {
                    $result[$key] = $this->sanitize($item);
                }
            }

            return $result;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_object($value)) {
            if (method_exists($value, '__toString')) {
                return $this->sanitizeString((string) $value);
            }

            return '[object '.get_class($value).']';
        }

        if (is_string($value)) {
            return $this->sanitizeString($value);
        }

        if (is_resource($value)) {
            return '[resource]';
        }

        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            return $value;
        }

        return (string) $value;
    }

    private function sanitizeString(string $value): string
    {
        $pattern = '/((?:`|")?[A-Za-z0-9_]*(?:pass|password|token|secret|aktivasi|remember_token)(?:`|")?\s*=\s*)'
            .'(\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.)*"|[A-Za-z0-9_@.\-]+)/i';

        $redacted = preg_replace_callback($pattern, function ($m) {
            return $m[1]."'[REDACTED]'";
        }, $value);

        return $this->limit($redacted ?? $value, 1000);
    }

    private function isSensitiveKey(string $key): bool
    {
        return (bool) preg_match('/pass|password|token|secret|aktivasi|remember/i', $key);
    }

    private function stringifyBinding($value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if ($value instanceof \DateTimeInterface) {
            return "'".$value->format('Y-m-d H:i:s')."'";
        }
        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR);

            return $encoded === false ? "'[object]'" : $encoded;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'".str_replace("'", "''", (string) $value)."'";
    }

    private function splitTopLevel(string $input, string $delimiter): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $ch = $input[$i];

            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $end = $this->skipQuoted($input, $i);
                $current .= substr($input, $i, $end - $i);
                $i = $end - 1;
                continue;
            }

            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            }

            if ($ch === $delimiter && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }

            $current .= $ch;
        }

        $parts[] = $current;

        return $parts;
    }

    private function topLevelEqualsPos(string $item): ?int
    {
        $depth = 0;
        $len = strlen($item);

        for ($i = 0; $i < $len; $i++) {
            $ch = $item[$i];

            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $i = $this->skipQuoted($item, $i) - 1;
                continue;
            }

            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($ch === '=' && $depth === 0) {
                // Lewati operator perbandingan (>=, <=, <>, !=, <=>)
                $next = $item[$i + 1] ?? '';
                $prev = $i > 0 ? $item[$i - 1] : '';
                if ($next === '>' || $prev === '>' || $prev === '<' || $prev === '!' || $prev === '=') {
                    continue;
                }

                return $i;
            }
        }

        return null;
    }

    private function skipQuoted(string $s, int $i): int
    {
        $quote = $s[$i];
        $len = strlen($s);
        $i++;

        while ($i < $len) {
            if ($s[$i] === '\\') {
                $i += 2;
                continue;
            }
            if ($s[$i] === $quote) {
                if ($i + 1 < $len && $s[$i + 1] === $quote) {
                    $i += 2;
                    continue;
                }

                return $i + 1;
            }
            $i++;
        }

        return $i;
    }

    private function stripIdentifier(string $value): string
    {
        $value = trim($value);
        if (strpos($value, '.') !== false) {
            $parts = explode('.', $value);
            $value = end($parts);
        }

        return trim($value, "`\"[] \t\n\r");
    }

    private function firstNonEmpty(array $candidates)
    {
        foreach ($candidates as $candidate) {
            if ($candidate === null) {
                continue;
            }
            if (is_string($candidate) && trim($candidate) === '') {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    private function limit($value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max);
        }

        return substr($value, 0, $max);
    }
}
