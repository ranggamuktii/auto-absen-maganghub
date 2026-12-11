<?php
declare(strict_types=1);

final class MagangHub
{
    private const API = 'https://monev-api.maganghub.kemnaker.go.id/api/v1';
    private const ACCOUNT = 'https://account.kemnaker.go.id';
    private const SITE = 'https://monev.maganghub.kemnaker.go.id';
    private const HOSTS = ['account.kemnaker.go.id', 'monev.maganghub.kemnaker.go.id', 'monev-api.maganghub.kemnaker.go.id'];
    private CurlHandle $http;
    private string $token;
    public array $profile = [];

    public function __construct()
    {
        $this->http = curl_init();
        curl_setopt_array($this->http, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'MagangHub Participant Portal',
        ]);
    }

    private function request(string $url, ?array $body = null, array $headers = []): array
    {
        for ($hop = 0; $hop < 8; $hop++) {
            $parts = parse_url($url);
            // Server SSO kadang mengembalikan alamat http:// untuk domainnya sendiri; selalu naikkan ke https.
            if (($parts['scheme'] ?? '') === 'http' && (($parts['port'] ?? 80) === 80) && in_array($parts['host'] ?? '', self::HOSTS, true)) {
                $url = 'https://' . substr($url, 7);
                $parts = parse_url($url);
            }
            if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
                || ($parts['port'] ?? 443) !== 443 || !in_array($parts['host'] ?? '', self::HOSTS, true)) throw new RuntimeException('Tujuan SSO tidak valid: ' . ($parts['scheme'] ?? '?') . '://' . ($parts['host'] ?? '?') . ':' . ($parts['port'] ?? 443));
            curl_setopt($this->http, CURLOPT_URL, $url);
            curl_setopt($this->http, CURLOPT_HTTPHEADER, $headers);
            if ($body === null) curl_setopt($this->http, CURLOPT_HTTPGET, true);
            else curl_setopt($this->http, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
            $result = curl_exec($this->http);
            $status = curl_getinfo($this->http, CURLINFO_RESPONSE_CODE);
            $where = $parts['host'] . ($parts['path'] ?? ''); // Tanpa query: berisi code dan state SSO.
            if ($result === false) throw new RuntimeException('Koneksi ke MagangHub gagal (' . curl_strerror(curl_errno($this->http)) . ") di $where");
            if ($status >= 300 && $status < 400 && $body === null && !$headers) {
                $url = curl_getinfo($this->http, CURLINFO_REDIRECT_URL);
                continue;
            }
            // Form login yang menolak: percobaan ulang dibatasi supaya akun tidak terkunci.
            if ($body !== null && $url === self::ACCOUNT . '/auth/login' && in_array($status, [400, 401, 403, 422, 429], true)) {
                throw new RuntimeException("Login ditolak Kemnaker (HTTP $status). Periksa email dan kata sandi.");
            }
            if ($status < 200 || $status >= 300) throw new RuntimeException("Permintaan MagangHub ditolak (HTTP $status) di $where");
            return [$result, $url];
        }
        throw new RuntimeException('Redirect SSO berulang.');
    }

    public function login(string $username, string $password): string
    {
        // Selalu mulai dari sesi kosong: dengan cookie lama, SSO tidak menampilkan form login lagi.
        curl_setopt($this->http, CURLOPT_COOKIELIST, 'ALL');
        $headers = ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'];
        [$raw] = $this->request(self::API . '/auth/login', null, $headers);
        $sso = json_decode($raw, true) ?? trim($raw);
        parse_str(parse_url($sso, PHP_URL_QUERY) ?: '', $params);
        [$html] = $this->request($sso);
        $doc = new DOMDocument();
        @$doc->loadHTML($html, LIBXML_NONET);
        $csrf = (new DOMXPath($doc))->evaluate('string(//meta[@name="csrf-token"]/@content)');
        if (!$csrf || empty($params['state'])) throw new RuntimeException('Halaman SSO berubah.');
        [$raw] = $this->request(self::ACCOUNT . '/auth/login', compact('username', 'password'),
            [...$headers, 'Content-Type: application/json', 'X-CSRF-TOKEN: ' . $csrf, 'Origin: ' . self::ACCOUNT, 'Referer: ' . $sso]);
        $redirect = json_decode($raw, true)['data']['redirect_uri'] ?? '';
        if (!$redirect) throw new RuntimeException('Login ditolak Kemnaker. Periksa email dan kata sandi.');
        [, $final] = $this->request($redirect);
        parse_str(parse_url($final, PHP_URL_QUERY) ?: '', $callback);
        if (empty($callback['code']) || ($callback['state'] ?? $params['state']) !== $params['state']) {
            throw new RuntimeException('Callback SSO tidak valid.');
        }
        [$raw] = $this->request(self::API . '/auth/login/callback?' . http_build_query([
            'code' => $callback['code'], 'state' => $params['state'],
        ]), null, $headers);
        $data = json_decode($raw, true);
        $this->token = $data['access_token'] ?? $data['data']['access_token'] ?? '';
        if (!$this->token) throw new RuntimeException('Token kosong.');
        $profile = $this->api('/users/me');
        $this->profile = $profile['data'] ?? $profile;
        $id = $this->profile['id'] ?? null;
        if ((!is_int($id) && !is_string($id)) || trim((string)$id) === '' || strlen((string)$id) > 128) {
            throw new RuntimeException('Identitas peserta tidak tersedia.');
        }
        return (string)$id;
    }

    public function api(string $path, ?array $payload = null): array
    {
        [$raw] = $this->request(self::API . $path, $payload, [
            'Authorization: Bearer ' . $this->token, 'Content-Type: application/json',
            'Accept: application/json', 'Origin: ' . self::SITE, 'Referer: ' . self::SITE . '/',
        ]);
        return json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    }
}
