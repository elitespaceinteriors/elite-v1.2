<?php

namespace App\Mail;

use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

/** Creates an SMTP transport pinned to a previously verified public IP. */
final class PinnedSmtpTransportFactory
{
    /** @param array<string,mixed> $config */
    public function create(array $config): TransportInterface
    {
        $host = (string) ($config['host'] ?? '');
        $resolvedAddress = (string) ($config['resolved_address'] ?? '');
        if ($host === '' || filter_var($resolvedAddress, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new \InvalidArgumentException('An approved DNS host and verified public IP are required.');
        }

        $dsn = new Dsn(
            (string) ($config['scheme'] ?? 'smtp'),
            $host,
            filled($config['username'] ?? null) ? (string) $config['username'] : null,
            filled($config['password'] ?? null) ? (string) $config['password'] : null,
            (int) ($config['port'] ?? 587),
            ['timeout' => min(max((int) ($config['timeout'] ?? 5), 1), 10), 'local_domain' => $config['local_domain'] ?? null],
        );
        $transport = (new EsmtpTransportFactory)->create($dsn);
        $stream = $transport->getStream();
        if (! $stream instanceof SocketStream) {
            throw new \RuntimeException('Expected a socket-backed SMTP transport.');
        }

        $stream->setHost(str_contains($resolvedAddress, ':') ? '['.$resolvedAddress.']' : $resolvedAddress);
        $stream->setStreamOptions(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);

        return $transport;
    }
}
