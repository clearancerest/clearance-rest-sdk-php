<?php

namespace ClearanceRest\Services;

use ClearanceRest\Transport;

/**
 * Servis sınıflarının ortak tabanı: isteği `Transport`'a `service` / `op` label'larıyla iletir.
 *
 * @internal
 */
abstract class Service
{
	/** Inspector `service` label'ı ve `op` öneki. */
	protected const SERVICE = '';

	public function __construct(protected readonly Transport $transport)
	{
	}

	/**
	 * @param array<string, scalar|null> $query
	 * @param array<string, string> $headers
	 * @return array<string, mixed>
	 */
	protected function call(
		string $op,
		string $method,
		string $path,
		array $query = [],
		mixed $body = null,
		array $headers = [],
		bool $waits = false,
		?int $timeout = null,
		bool $raw = false,
	): array {
		return $this->transport->request(static::SERVICE, static::SERVICE . '.' . $op, $method, $path, $query, $body, $headers, $waits, $timeout, $raw);
	}

	/** Yol parçasını URL kodlar; boş parça başka bir uca denk geleceği için reddedilir. */
	protected function segment(string $value, string $name = 'id'): string
	{
		if ($value === '') {
			throw new \InvalidArgumentException("{$name} is required.");
		}

		return rawurlencode($value);
	}
}
