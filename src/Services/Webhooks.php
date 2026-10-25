<?php

namespace ClearanceRest\Services;

use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Query;
use ClearanceRest\Transport;

/**
 * Projenin GİDEN webhook abonelikleri: olaylar projenin kendi URL'ine imzalı HTTP POST ile
 * iletilir (bkz. clearance-rest-core API.md). Gelen platform webhook'larıyla ilgisi yoktur.
 */
final class Webhooks
{
	private const SIGNATURE_TOLERANCE_SEC = 300;

	public function __construct(
		private readonly Transport $transport,
		private readonly string $baseUrl,
	) {
	}

	/**
	 * @param array<string, mixed>|\stdClass|null $body
	 * @param array<string, string|int|null> $params
	 * @return array<string, mixed>
	 */
	private function call(string $op, string $method, string $path, array|\stdClass|null $body = null, array $params = [], ?int $timeout = null): array
	{
		return $this->transport->send(Transport::buildUrl($this->baseUrl, $path, $params), [
			'method' => $method,
			'body' => $body,
			'timeout' => $timeout,
			'service' => 'webhooks',
			'labels' => [ 'op' => "webhooks.{$op}" ],
		]);
	}

	private function requireId(string $id): string
	{
		if ($id === '') {
			throw new ChallengeRequestException('id is required.', service: 'webhooks');
		}

		return rawurlencode($id);
	}

	/**
	 * Abone olunabilir olay tiplerinin kataloğu (`GET /webhooks/event-types`).
	 *
	 * @return array<string, mixed>
	 */
	public function eventTypes(?int $timeout = null): array
	{
		return $this->call('event_types', 'GET', '/event-types', timeout: $timeout);
	}

	/**
	 * Endpoint oluşturur (`POST /webhooks/endpoints`). Yanıttaki `endpoint['secret']` yalnızca
	 * burada ve `rotateSecret`'ta döner.
	 *
	 * @param string $url `https` URL (yalnızca localhost için `http`)
	 * @param string[] $eventTypes tam ad, `number.*`, `email_account.*` ya da `*`
	 * @param string|null $secret verilmezse sunucu üretir
	 * @return array<string, mixed>
	 */
	public function createEndpoint(string $url, array $eventTypes, ?string $description = null, ?bool $enabled = null, ?string $secret = null, ?int $timeout = null): array
	{
		$body = array_filter([
			'url' => $url,
			'event_types' => $eventTypes,
			'description' => $description,
			'enabled' => $enabled,
			'secret' => $secret,
		], static fn ($v) => $v !== null);

		return $this->call('create_endpoint', 'POST', '/endpoints', $body, timeout: $timeout);
	}

	/** @return array<string, mixed> */
	public function listEndpoints(?int $timeout = null): array
	{
		return $this->call('list_endpoints', 'GET', '/endpoints', timeout: $timeout);
	}

	/** @return array<string, mixed> */
	public function getEndpoint(string $id, ?int $timeout = null): array
	{
		return $this->call('get_endpoint', 'GET', "/endpoints/{$this->requireId($id)}", timeout: $timeout);
	}

	/**
	 * Endpoint'i günceller (`PATCH /webhooks/endpoints/:id`). Yalnızca verilen alanlar gönderilir;
	 * `$enabled = true` otomatik devre dışı kalmış endpoint'i yeniden etkinleştirir.
	 *
	 * @param string[]|null $eventTypes
	 * @return array<string, mixed>
	 */
	public function updateEndpoint(string $id, ?string $url = null, ?array $eventTypes = null, ?string $description = null, ?bool $enabled = null, ?int $timeout = null): array
	{
		$body = array_filter([
			'url' => $url,
			'event_types' => $eventTypes,
			'description' => $description,
			'enabled' => $enabled,
		], static fn ($v) => $v !== null);

		return $this->call('update_endpoint', 'PATCH', "/endpoints/{$this->requireId($id)}", $body === [] ? new \stdClass() : $body, timeout: $timeout);
	}

	/** @return array<string, mixed> */
	public function deleteEndpoint(string $id, ?int $timeout = null): array
	{
		return $this->call('delete_endpoint', 'DELETE', "/endpoints/{$this->requireId($id)}", timeout: $timeout);
	}

	/**
	 * Yeni imza anahtarı üretir; eski anahtar hemen geçersiz olur (`POST .../rotate-secret`).
	 *
	 * @return array<string, mixed>
	 */
	public function rotateSecret(string $id, ?int $timeout = null): array
	{
		return $this->call('rotate_secret', 'POST', "/endpoints/{$this->requireId($id)}/rotate-secret", timeout: $timeout);
	}

	/**
	 * Endpoint'e `webhook.test` olayı gönderir; `delivery_id` döner (`POST .../test`).
	 *
	 * @return array<string, mixed>
	 */
	public function testEndpoint(string $id, ?int $timeout = null): array
	{
		return $this->call('test_endpoint', 'POST', "/endpoints/{$this->requireId($id)}/test", timeout: $timeout);
	}

	/**
	 * Endpoint'in teslim kayıtları (`GET /webhooks/endpoints/:id/deliveries`), en yeni önce.
	 *
	 * @param string|null $status `pending` | `succeeded` | `failed`
	 * @return array<string, mixed>
	 */
	public function listDeliveries(string $id, ?string $status = null, ?int $limit = null, ?string $cursor = null, ?int $timeout = null): array
	{
		return $this->call('list_deliveries', 'GET', "/endpoints/{$this->requireId($id)}/deliveries", params: [ 'status' => $status, 'limit' => $limit, 'cursor' => $cursor ], timeout: $timeout);
	}

	/**
	 * `listDeliveries`'i sayfalar arasında teslim teslim dolaşır.
	 *
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterateDeliveries(string $id, ?string $status = null, ?int $limit = null, ?string $cursor = null, ?int $timeout = null): \Generator
	{
		yield from Query::paginate(fn (?string $next) => $this->listDeliveries($id, $status, $limit, $next, $timeout), 'deliveries', $cursor);
	}

	/**
	 * Tek teslim kaydı; gönderilen olayın `payload`'ını içerir (`GET /webhooks/deliveries/:id`).
	 *
	 * @return array<string, mixed>
	 */
	public function getDelivery(string $id, ?int $timeout = null): array
	{
		return $this->call('get_delivery', 'GET', "/deliveries/{$this->requireId($id)}", timeout: $timeout);
	}

	/**
	 * Başarısız (`failed`) bir teslimi yeniden kuyruğa alır (`POST /webhooks/deliveries/:id/retry`).
	 *
	 * @return array<string, mixed>
	 */
	public function retryDelivery(string $id, ?int $timeout = null): array
	{
		return $this->call('retry_delivery', 'POST', "/deliveries/{$this->requireId($id)}/retry", timeout: $timeout);
	}

	/**
	 * Ağ isteği yapmadan teslimin imzasını ve zaman damgasını doğrular. Ham gövdeyi AYRIŞTIRMADAN verin.
	 *
	 * `X-Webhook-Signature` = `v1=` + hex(HMAC-SHA256(secret, "<X-Webhook-Timestamp>.<ham gövde>")).
	 *
	 * @param string $rawBody ham istek gövdesi
	 * @param array<string, string|string[]|null> $headers istek başlıkları (büyük/küçük harf duyarsız;
	 *   ör. `getallheaders()` ya da Laravel'de `$request->headers->all()`)
	 * @param string $secret endpoint'in `whsec_...` imza anahtarı
	 * @param int $toleranceSec zaman damgası toleransı (saniye)
	 * @param int|null $nowSec testler için şimdiki zaman (saniye)
	 */
	public static function verifySignature(string $rawBody, array $headers, string $secret, int $toleranceSec = self::SIGNATURE_TOLERANCE_SEC, ?int $nowSec = null): bool
	{
		$timestamp = self::headerValue($headers, 'x-webhook-timestamp');
		$signature = self::headerValue($headers, 'x-webhook-signature');
		if ($timestamp === null || $signature === null || !is_numeric($timestamp)) {
			return false;
		}

		if (abs(($nowSec ?? time()) - (int) $timestamp) > $toleranceSec) {
			return false;
		}

		$expected = 'v1=' . hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);

		return hash_equals($expected, $signature);
	}

	/**
	 * İmzayı doğrular ve olay zarfını (`['id', 'type', 'created_at', 'data']`) döner; imza geçersizse
	 * ya da gövde JSON değilse `ChallengeRequestException` fırlatır.
	 *
	 * @param array<string, string|string[]|null> $headers
	 * @return array<string, mixed>
	 */
	public static function constructEvent(string $rawBody, array $headers, string $secret, int $toleranceSec = self::SIGNATURE_TOLERANCE_SEC, ?int $nowSec = null): array
	{
		if (!self::verifySignature($rawBody, $headers, $secret, $toleranceSec, $nowSec)) {
			throw new ChallengeRequestException('invalid webhook signature', status: 400, service: 'webhooks');
		}

		$event = json_decode($rawBody, true);
		if (!is_array($event)) {
			throw new ChallengeRequestException('the webhook body is not JSON', status: 400, service: 'webhooks');
		}

		return $event;
	}

	/** @param array<string, string|string[]|null> $headers */
	private static function headerValue(array $headers, string $name): ?string
	{
		foreach ($headers as $key => $value) {
			if (strtolower((string) $key) !== $name) {
				continue;
			}
			$value = is_array($value) ? ($value[0] ?? null) : $value;

			return ($value === null || $value === '') ? null : (string) $value;
		}

		return null;
	}
}
