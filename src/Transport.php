<?php

namespace ClearanceRest;

use ClearanceRest\Exceptions\ApiException;
use ClearanceRest\Exceptions\NetworkException;
use ClearanceRest\Exceptions\RequestTimeoutException;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Servis isteklerini yürütür: başlıklar (`X-Client`, `X-API-Key`, `X-Service-Timeout`), istemci
 * tarafı süre sınırı, yanıt çözümleme ve hata eşlemesi ({@see ErrorFactory}).
 *
 * Bekleyen uçlarda (`$waits`) sunucuya `X-Service-Timeout` gönderilir ve istemci süre sınırı
 * sunucu beklemesi + `graceMs` olur; diğer uçlarda süre sınırı `requestTimeoutMs`'tir.
 *
 * `$inspector` verilirse her isteğin yaşam döngüsü (`request`, `response`, `body`, `error`,
 * `settled`) ona bildirilir. Olaylar burada üretilir (Guzzle middleware'i değil), çünkü
 * enjekte edilen `$httpClient`'ın handler yığınına müdahale edilemez. Inspector nesnesi yapısal
 * olarak kullanılır (`onRequest`, `onResponse`, `onBody`, `onError`, `onSettled`); inspector
 * paketi kurulu olmak zorunda değildir.
 *
 * @internal
 */
final class Transport
{
	public const CLIENT_NAME = 'sdk-php';

	/** @var array<string, string> */
	private readonly array $defaultHeaders;

	/**
	 * @param array<string, string> $headers her isteğe eklenen varsayılan başlıklar
	 * @param array<string, mixed> $baseLabels tüm isteklerin inspector olaylarına eklenen label'lar
	 */
	public function __construct(
		private readonly ClientInterface $httpClient,
		private readonly string $baseUrl,
		private readonly ?string $apiKey,
		array $headers = [],
		private readonly int $waitTimeoutMs = 120_000,
		private readonly int $requestTimeoutMs = 30_000,
		private readonly int $graceMs = 15_000,
		private readonly ?object $inspector = null,
		private readonly array $baseLabels = [],
	) {
		$this->defaultHeaders = $headers;
	}

	/**
	 * Taban adres, yol ve sorgu parametrelerinden tam URL kurar. `null` değerli parametreler
	 * atlanır; `bool` değerler `true`/`false` olur; değerler URL kodlanır (`+` -> `%2B`).
	 *
	 * @param array<string, scalar|null> $params
	 */
	public static function buildUrl(string $baseUrl, string $path, array $params = []): string
	{
		$pairs = [];
		foreach ($params as $key => $value) {
			if ($value === null) {
				continue;
			}
			$text = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
			$pairs[] = rawurlencode((string) $key) . '=' . rawurlencode($text);
		}

		$query = implode('&', $pairs);

		return rtrim($baseUrl, '/') . (str_starts_with($path, '/') ? $path : "/{$path}") . ($query !== '' ? "?{$query}" : '');
	}

	/**
	 * @param string $service inspector `service` label'ı (`numbers`, `emails`, ...)
	 * @param string $op inspector `op` label'ı (`numbers.rent`)
	 * @param array<string, scalar|null> $query
	 * @param array<string, string> $headers isteğe özgü başlıklar (`If-Match`)
	 * @param bool $waits uç uzun bekliyor: `X-Service-Timeout` gönderilir
	 * @param int|null $timeout bekleyen uçlarda bu çağrının bekleme süresi (ms); yoksa istemci varsayılanı
	 * @param bool $raw yanıt JSON değil, ham içerik (ek dosyası)
	 * @return array<string, mixed> çözülmüş JSON gövdesi; `$raw` ise `content`, `content_type`, `headers`
	 * @throws ApiException
	 * @throws NetworkException
	 */
	public function request(
		string $service,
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
		if ($timeout !== null && $timeout <= 0) {
			throw new \InvalidArgumentException('timeout must be a positive number of milliseconds.');
		}

		$method = strtoupper($method);
		$url = self::buildUrl($this->baseUrl, $path, $query);

		$requestHeaders = $this->headers($headers);
		if ($waits) {
			$serverTimeoutMs = $timeout ?? $this->waitTimeoutMs;
			$requestHeaders['X-Service-Timeout'] = (string) $serverTimeoutMs;
			$deadlineSeconds = ($serverTimeoutMs + $this->graceMs) / 1000;
		} else {
			$deadlineSeconds = $this->requestTimeoutMs / 1000;
		}

		$requestOptions = [
			'headers' => $requestHeaders,
			'timeout' => $deadlineSeconds,
			'connect_timeout' => min($deadlineSeconds, $this->requestTimeoutMs / 1000),
			'http_errors' => false,
		];
		if ($body !== null) {
			$requestOptions['json'] = $body;
		}

		$startedAt = microtime(true);
		$elapsedMs = static fn (): float => round((microtime(true) - $startedAt) * 1000, 3);
		$event = $this->inspector === null ? null : [
			'request_id' => $this->newRequestId(),
			'labels' => array_merge($this->baseLabels, $this->currentLabels(), [ 'service' => $service, 'op' => $op ]),
			'method' => $method,
			'url' => $url,
		];

		$this->notify('onRequest', $event, [
			'attempt' => 1,
			'headers' => $requestHeaders,
			'body' => $body !== null ? json_encode($body) : null,
		]);

		try {
			$response = $this->httpClient->request($method, $url, $requestOptions);
		} catch (GuzzleException $e) {
			$this->notify('onError', $event, [ 'attempt' => 1, 'phase' => 'network', 'error' => $e ]);
			$this->notify('onSettled', $event, [ 'attempts' => 1, 'outcome' => 'error', 'duration_ms' => $elapsedMs(), 'error' => $e ]);

			if ($this->isTimeout($e)) {
				throw new RequestTimeoutException('The request timed out (client deadline).', (int) ((microtime(true) - $startedAt) * 1000), $e);
			}

			throw new NetworkException("The network request failed: {$e->getMessage()}", $e);
		}

		$status = $response->getStatusCode();
		$responseHeaders = [];
		foreach ($response->getHeaders() as $name => $values) {
			$responseHeaders[strtolower((string) $name)] = implode(', ', $values);
		}
		$this->notify('onResponse', $event, [ 'attempt' => 1, 'status' => $status, 'headers' => $responseHeaders, 'duration_ms' => $elapsedMs() ]);

		$readStartedAt = microtime(true);
		$content = (string) $response->getBody();
		$isError = $status < 200 || $status >= 300;
		$decoded = ($raw && !$isError) ? null : $this->decode($content);
		$this->notify('onBody', $event, [
			'attempt' => 1,
			'bytes' => strlen($content),
			'parse_ok' => $raw && !$isError ? true : ($content === '' || json_last_error() === JSON_ERROR_NONE),
			'read_ms' => round((microtime(true) - $readStartedAt) * 1000, 3),
			// Ham ek dosyaları inspector'a taşınmaz.
			'raw_body' => $raw && !$isError ? null : $content,
		]);

		try {
			if ($isError || (is_array($decoded) && ($decoded['success'] ?? null) === false)) {
				throw ErrorFactory::create($status, $decoded);
			}

			if ($raw) {
				$result = [ 'content' => $content, 'content_type' => $responseHeaders['content-type'] ?? null, 'headers' => $responseHeaders ];
			} elseif (is_array($decoded)) {
				$result = $decoded;
			} else {
				throw new ApiException('The server returned an invalid response.', $status, null, [], $content);
			}
		} catch (ApiException $e) {
			$this->notify('onError', $event, [ 'attempt' => 1, 'phase' => 'domain', 'error' => $e ]);
			$this->notify('onSettled', $event, [ 'attempts' => 1, 'outcome' => 'error', 'duration_ms' => $elapsedMs(), 'error' => $e ]);

			throw $e;
		}

		$this->notify('onSettled', $event, [ 'attempts' => 1, 'outcome' => 'ok', 'duration_ms' => $elapsedMs() ]);

		return $result;
	}

	/**
	 * Başlık önceliği (sonraki öncekini ezer, büyük/küçük harf duyarsız): `X-Client` <
	 * istemci varsayılan başlıkları < `X-API-Key` < isteğe özgü başlıklar. `X-Client` sabittir.
	 *
	 * @param array<string, string> $perRequest
	 * @return array<string, string>
	 */
	private function headers(array $perRequest): array
	{
		$layers = [ $this->defaultHeaders ];
		if ($this->apiKey !== null) {
			$layers[] = [ 'X-API-Key' => $this->apiKey ];
		}
		$layers[] = $perRequest;
		$layers[] = [ 'X-Client' => self::CLIENT_NAME ];

		$merged = [ 'accept' => [ 'Accept', 'application/json' ] ];
		foreach ($layers as $layer) {
			foreach ($layer as $name => $value) {
				$merged[strtolower($name)] = [ $name, (string) $value ];
			}
		}

		$headers = [];
		foreach ($merged as [ $name, $value ]) {
			$headers[$name] = $value;
		}

		return $headers;
	}

	private function decode(string $content): mixed
	{
		if ($content === '') {
			return null;
		}

		$decoded = json_decode($content, true);

		// JSON olmayan gövde (ör. bir proxy'nin HTML hata sayfası) hata mesajına düşebilsin diye ham string kalır.
		return json_last_error() === JSON_ERROR_NONE ? $decoded : $content;
	}

	private function isTimeout(GuzzleException $e): bool
	{
		$message = $e->getMessage();

		// cURL errno 28 = CURLE_OPERATION_TIMEDOUT; Guzzle `timeout` / `connect_timeout` aşıldığında mesaja gömer.
		return str_contains($message, 'cURL error 28') || str_contains($message, 'timed out') || str_contains($message, 'timeout');
	}

	private function newRequestId(): string
	{
		if (class_exists(\InspectorRest\Transport::class) && method_exists(\InspectorRest\Transport::class, 'newRequestId')) {
			return \InspectorRest\Transport::newRequestId();
		}

		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	/** @return array<string, mixed> `Labels::with(...)` bağlamı; inspector paketi yoksa boş. */
	private function currentLabels(): array
	{
		if (class_exists(\InspectorRest\Labels::class) && method_exists(\InspectorRest\Labels::class, 'current')) {
			return \InspectorRest\Labels::current();
		}

		return [];
	}

	/**
	 * Inspector olayını gönderir. Gözlem katmanı hatası isteği bozmaz.
	 *
	 * @param array<string, mixed>|null $event
	 * @param array<string, mixed> $extra
	 */
	private function notify(string $hook, ?array $event, array $extra): void
	{
		if ($this->inspector === null || $event === null) {
			return;
		}

		try {
			$this->inspector->{$hook}($event + $extra);
		} catch (\Throwable $e) {
			error_log("[clearance-rest] inspector {$hook} failed: {$e->getMessage()}");
		}
	}
}
