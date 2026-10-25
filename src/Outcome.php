<?php

namespace ClearanceRest;

use ClearanceRest\Exceptions\ChallengeException;
use ClearanceRest\Exceptions\Internal\HttpException;
use ClearanceRest\Exceptions\Internal\OperationFailedException;
use ClearanceRest\Exceptions\Internal\PreconditionFailedException;
use ClearanceRest\Exceptions\Internal\ServiceTimeoutException;

/**
 * Bir yanıtı deklaratif kurallarla sınıflandırıp tipli hata fırlatır / değeri
 * döndürür. Her `Transport::send()` çağrısı için dört transport-düzeyi kural
 * (servis timeout'u, HTTP 412, HTTP 2xx dışı, `success === false`) otomatik olarak
 * en başa eklenir; servise özgü kurallar (varsa) bunların ardından denenir.
 *
 * Kural şekli: `[match, sonuç]` — `match` bir `(mixed $body, array $meta): bool`
 * callable'ı. Sonuç `'ok'` ise `$body` aynen döner; bir `ChallengeException`
 * alt sınıfının adıysa o sınıfın statik `fromBody($body, $meta)` fabrikası
 * çağrılıp fırlatılır. İlk eşleşen kural kazanır.
 */
final class Outcome
{
	/**
	 * @param array<int, array{0: callable(mixed, array): bool, 1: string}>|null $rules
	 *   Servise özgü kurallar. `null` ise varsayılan tek kural `[[herşey], 'ok']`'dur.
	 */
	public static function resolve(mixed $body, array $meta, ?array $rules = null): mixed
	{
		$rules ??= [ [ static fn () => true, 'ok' ] ];

		$chain = [
			[ static fn ($b) => is_array($b) && ($b['error'] ?? null) === 'timeout', ServiceTimeoutException::class ],
			[ static fn ($b, $m) => ($m['status'] ?? null) === 412, PreconditionFailedException::class ],
			[ static fn ($b, $m) => isset($m['status']) && ($m['status'] < 200 || $m['status'] >= 300), HttpException::class ],
			[ static fn ($b) => is_array($b) && ($b['success'] ?? null) === false, OperationFailedException::class ],
			...$rules,
		];

		foreach ($chain as [ $match, $result ]) {
			if (!$match($body, $meta)) {
				continue;
			}

			if ($result === 'ok') {
				return $body;
			}

			/** @var class-string<ChallengeException> $result */
			throw $result::fromBody($body, $meta);
		}

		throw new ChallengeException('unexpected challenge response', status: $meta['status'] ?? null, data: $body, service: $meta['service'] ?? null);
	}
}
