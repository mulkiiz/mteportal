<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die('Permintaan tidak valid (CSRF). Muat ulang halaman.');
    }
}

function base_url(string $path = ''): string {
    static $base = null;
    if ($base === null) {
        $publicDir = str_replace('\\', '/', realpath(__DIR__ . '/../public') ?: '');
        $scriptFile = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if ($publicDir && $scriptFile && strpos($scriptFile, $publicDir) === 0) {
            $rel = substr($scriptFile, strlen($publicDir));
            if ($rel !== '' && substr($scriptName, -strlen($rel)) === $rel) {
                $base = rtrim(substr($scriptName, 0, -strlen($rel)), '/');
            }
        }
        if ($base === null) {
            $base = rtrim(dirname($scriptName), '/');
        }
        // Jika diakses lewat alias /mte/komisi, pertahankan prefix /komisi
        $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        if (preg_match('#^(.*?/komisi)(?:/|$)#', $reqPath, $m)) {
            $base = rtrim($m[1], '/');
        }
    }
    $path = ltrim($path, '/');
    if ($path === '') {
        return $base === '' ? '/' : $base . '/';
    }
    if ($path[0] === '?') {
        return ($base === '' ? '/' : $base . '/') . $path;
    }
    return $base . '/' . $path;
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): array {
    $user = current_user();
    if (!$user) {
        header('Location: ' . base_url(''));
        exit;
    }
    return $user;
}

function require_role(array $roles): array {
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        die('Akses ditolak.');
    }
    return $user;
}

function role_label(string $role): string {
    return $role === 'bapendik' ? 'Bapendik FT' : 'Mahasiswa';
}
