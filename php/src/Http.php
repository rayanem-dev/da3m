<?php
/** Appels HTTP sortants (passerelle SMS) : curl, sinon flux PHP. Jamais de redirection suivie. */
final class Http {
    public static array $sent = []; // captures des tests (config « http_capture »)
    public static function post(string $url, string $json, array $headers = []): int {
        if (conf('http_capture')) { self::$sent[] = ['url' => $url, 'body' => $json, 'headers' => $headers]; return (int)conf('http_capture_code', 200); }
        $h = array_merge(['Content-Type: application/json'], $headers);
        if (function_exists('curl_init')) {
            $c = curl_init($url);
            curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8]);
            curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $code;
        }
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $h), 'content' => $json, 'timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0]]);
        @file_get_contents($url, false, $ctx);
        foreach (($http_response_header ?? []) as $l) if (preg_match('~^HTTP/\S+\s+(\d{3})~', $l, $m)) return (int)$m[1];
        return 0;
    }
}
