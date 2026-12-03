<?php

namespace App\Services;

final class SmtpConnectionTester
{
    /** @return array{ok:bool,message:string} */
    public function test(string $host, int $port, string $mode, int $timeout = 5): array
    {
        if (! in_array(strtolower($host), config('operations.approved_smtp_hosts', []), true)) {
            return ['ok' => false, 'message' => 'Host is not in the deployment-managed SMTP allowlist.'];
        }
        if (! in_array($mode, ['tls', 'starttls'], true) || ! in_array($port, $mode === 'tls' ? [465] : [587], true)) {
            return ['ok' => false, 'message' => 'Use approved TLS on port 465 or STARTTLS on port 587.'];
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return ['ok' => false, 'message' => 'Use an allowlisted DNS host instead of an IP address.'];
        }

        $timeout = min(max($timeout, 1), 5);
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true];
        $scheme = $mode === 'tls' ? 'tls' : 'tcp';
        $context = stream_context_create(['ssl' => $ssl]);
        $socket = @stream_socket_client("{$scheme}://{$host}:{$port}", $errorCode, $errorMessage, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (! is_resource($socket)) {
            return ['ok' => false, 'message' => 'The approved SMTP endpoint could not be reached.'];
        }

        try {
            stream_set_timeout($socket, $timeout);
            if ($mode === 'tls') {
                return ['ok' => true, 'message' => 'TLS connection and certificate validation succeeded. SMTP authentication and email delivery were not tested.'];
            }

            $greeting = $this->readReply($socket);
            if (! str_starts_with($greeting, '220')) {
                return ['ok' => false, 'message' => 'SMTP server did not provide the expected greeting.'];
            }
            $ehlo = "EHLO elite-mboq.local\r\n";
            fwrite($socket, $ehlo);
            if (! str_starts_with($this->readReply($socket), '250')) {
                return ['ok' => false, 'message' => 'SMTP server rejected the EHLO handshake.'];
            }
            fwrite($socket, "STARTTLS\r\n");
            if (! str_starts_with($this->readReply($socket), '220')) {
                return ['ok' => false, 'message' => 'SMTP server did not accept STARTTLS.'];
            }
            $secured = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            return $secured === true
                ? ['ok' => true, 'message' => 'STARTTLS and certificate validation succeeded. SMTP authentication and email delivery were not tested.']
                : ['ok' => false, 'message' => 'The SMTP TLS handshake failed certificate or protocol validation.'];
        } catch (\Throwable) {
            return ['ok' => false, 'message' => 'The SMTP diagnostic failed; server details were suppressed.'];
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private function readReply($socket): string
    {
        $first = fgets($socket, 513);
        if (! is_string($first)) {
            return '';
        }
        $reply = substr($first, 0, 3);
        while (strlen($first) > 3 && $first[3] === '-') {
            $first = fgets($socket, 513) ?: '';
            if (strlen($first) < 4 || substr($first, 0, 3) !== $reply) {
                return '';
            }
        }
        return $reply;
    }
}
