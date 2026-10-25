<?php

namespace ClearanceRest;

use ClearanceRest\Services\Account;
use ClearanceRest\Services\Captchas;
use ClearanceRest\Services\Emails;
use ClearanceRest\Services\Numbers;
use ClearanceRest\Services\Webhooks;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;

/**
 * clearance.rest istemcisi: numaralar, e-postalar, captchalar, webhook'lar ve hesap.
 *
 * ```php
 * $client = new Client(['api_key' => 'cr_live_...']);
 * $rental = $client->numbers->rent(type: 'temporary', country: 'US', service: 'tg');
 * $sms = $client->numbers->waitForSms($rental['item']['phone_number']);
 * ```
 *
 * Seçenekler (hepsi isteğe bağlı):
 *
 * - `api_key`: `X-API-Key` olarak gönderilir. Verilmezse `CLEARANCE_REST_API_KEY` ortam
 *   değişkeni okunur. `headers` içinde `Authorization` varsa `api_key` zorunlu değildir.
 * - `base_url`: varsayılan `https://api.clearance.rest`; verilmezse `CLEARANCE_REST_BASE_URL` okunur.
 * - `headers`: her isteğe eklenen başlıklar. `X-Client` her zaman `sdk-php`'dir.
 * - `timeout`: bekleyen uçların (`numbers->waitForSms`, `emails->wait`, `captchas->resolve`)
 *   varsayılan bekleme süresi, ms (varsayılan 120000). `X-Service-Timeout` olarak gönderilir;
 *   çağrı başına `timeout` parametresi bunu ezer.
 * - `request_timeout`: diğer uçların istemci süre sınırı, ms (varsayılan 30000).
 * - `grace_ms`: bekleyen uçlarda istemci süre sınırının sunucu beklemesine eklediği pay, ms (varsayılan 15000).
 * - `http_client`: enjekte edilebilir `GuzzleHttp\ClientInterface`; testlerde `MockHandler` tabanlı
 *   bir client verilebilir.
 * - `inspector`: isteğe bağlı inspector nesnesi (örn. `InspectorRest\Inspector`). `onRequest`,
 *   `onResponse`, `onBody`, `onError` ve `onSettled` metodlarını sunan herhangi bir nesne olur;
 *   inspector paketi kurulu olmak zorunda değildir. Verilmezse olay gönderilmez.
 * - `labels`: tüm isteklerin inspector olaylarına eklenen label'lar. Çağrı ağacına label eklemek
 *   için inspector paketinin `Labels::with(...)` bağlamı kullanılabilir.
 */
final class Client
{
	public const DEFAULT_BASE_URL = 'https://api.clearance.rest';

	private const OPTIONS = [ 'api_key', 'base_url', 'headers', 'timeout', 'request_timeout', 'grace_ms', 'http_client', 'inspector', 'labels' ];
	private const INSPECTOR_HOOKS = [ 'onRequest', 'onResponse', 'onBody', 'onError', 'onSettled' ];

	public readonly Numbers $numbers;
	public readonly Emails $emails;
	public readonly Captchas $captchas;
	public readonly Webhooks $webhooks;
	public readonly Account $account;

	/**
	 * @param array{
	 *   api_key?: string|null,
	 *   base_url?: string|null,
	 *   headers?: array<string, string>,
	 *   timeout?: int,
	 *   request_timeout?: int,
	 *   grace_ms?: int,
	 *   http_client?: ClientInterface|null,
	 *   inspector?: object|null,
	 *   labels?: array<string, mixed>,
	 * } $options
	 * @throws \InvalidArgumentException bilinmeyen seçenek, geçersiz değer ya da API anahtarı yok
	 */
	public function __construct(array $options = [])
	{
		$unknown = array_diff(array_keys($options), self::OPTIONS);
		if ($unknown !== []) {
			throw new \InvalidArgumentException('Unknown client option(s): ' . implode(', ', $unknown) . '.');
		}

		$headers = $options['headers'] ?? [];
		$apiKey = $options['api_key'] ?? self::env('CLEARANCE_REST_API_KEY');
		if ($apiKey === null && !self::hasHeader($headers, 'Authorization')) {
			throw new \InvalidArgumentException('An API key is required: pass the "api_key" option, set CLEARANCE_REST_API_KEY or send an Authorization header.');
		}

		$baseUrl = rtrim($options['base_url'] ?? self::env('CLEARANCE_REST_BASE_URL') ?? self::DEFAULT_BASE_URL, '/');
		$inspector = $options['inspector'] ?? null;
		if ($inspector !== null) {
			foreach (self::INSPECTOR_HOOKS as $hook) {
				if (!is_object($inspector) || !method_exists($inspector, $hook)) {
					throw new \InvalidArgumentException("The inspector must provide the {$hook}() method.");
				}
			}
		}

		$transport = new Transport(
			$options['http_client'] ?? new GuzzleClient(),
			$baseUrl,
			$apiKey,
			$headers,
			self::positive($options['timeout'] ?? 120_000, 'timeout'),
			self::positive($options['request_timeout'] ?? 30_000, 'request_timeout'),
			self::positive($options['grace_ms'] ?? 15_000, 'grace_ms'),
			$inspector,
			$options['labels'] ?? [],
		);

		$this->numbers = new Numbers($transport);
		$this->emails = new Emails($transport);
		$this->captchas = new Captchas($transport);
		$this->webhooks = new Webhooks($transport);
		$this->account = new Account($transport);
	}

	/** @param array<string, string> $headers */
	private static function hasHeader(array $headers, string $name): bool
	{
		foreach ($headers as $key => $value) {
			if (strcasecmp((string) $key, $name) === 0 && (string) $value !== '') {
				return true;
			}
		}

		return false;
	}

	private static function positive(mixed $value, string $name): int
	{
		if (!is_int($value) || $value <= 0) {
			throw new \InvalidArgumentException("The \"{$name}\" option must be a positive integer (milliseconds).");
		}

		return $value;
	}

	private static function env(string $name): ?string
	{
		$value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

		return ($value === false || $value === null || $value === '') ? null : (string) $value;
	}
}
