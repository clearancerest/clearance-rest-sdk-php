<?php

namespace ClearanceRest\Services;

use ClearanceRest\Exceptions\WebhookSignatureException;
use ClearanceRest\Query;

/**
 * Projenin GİDEN webhook abonelikleri (`/webhooks`): olaylar projenin kendi URL'ine imzalı bir
 * HTTP POST ile iletilir. Alıcı tarafta `verifySignature` / `constructEvent` kullanılır.
 */
final class Webhooks extends Service
{
	protected const SERVICE = 'webhooks';

	private const SIGNATURE_TOLERANCE_SEC = 300;

	/**
	 * Abone olunabilir olay tiplerinin kataloğu (`GET /webhooks/event-types`). `opt_in` olaylar
	 * yalnızca tam adıyla abone olunursa gönderilir.
	 *
	 * @return array<string, mixed> `event_types[]: { type, description, opt_in }`
	 */
	public function eventTypes(): array
	{
		return $this->call('event_types', 'GET', '/webhooks/event-types');
	}

	/**
	 * Endpoint'ler (`GET /webhooks/endpoints`); `secret` dönmez.
	 *
	 * @return array<string, mixed> `endpoints[]`
	 */
	public function listEndpoints(): array
	{
		return $this->call('list_endpoints', 'GET', '/webhooks/endpoints');
	}

	/**
	 * Endpoint oluşturur (`POST /webhooks/endpoints`); projede en çok 20 endpoint olabilir.
	 * `endpoint.secret` yalnızca bu yanıtta ve `rotateSecret`'ta döner.
	 *
	 * @param string $url `https` URL (yalnızca localhost için `http`)
	 * @param string[] $eventTypes tam ad, `number.*`, `email_account.*`, `balance.*` ya da `*`
	 * @param string|null $secret 16-128 karakter; verilmezse sunucu üretir
	 * @return array<string, mixed> `endpoint`
	 */
	public function createEndpoint(string $url, array $eventTypes, ?string $description = null, ?bool $enabled = null, ?string $secret = null): array
	{
		return $this->call('create_endpoint', 'POST', '/webhooks/endpoints', body: Query::present([
			'url' => $url,
			'event_types' => array_values($eventTypes),
			'description' => $description,
			'enabled' => $enabled,
			'secret' => $secret,
		]));
	}

	/**
	 * @return array<string, mixed> `endpoint`
	 */
	public function getEndpoint(string $id): array
	{
		return $this->call('get_endpoint', 'GET', '/webhooks/endpoints/' . $this->segment($id));
	}

	/**
	 * Endpoint'i günceller (`PATCH /webhooks/endpoints/{id}`); yalnızca verilen alanlar gönderilir.
	 * `enabled: true` otomatik devre dışı kalmış endpoint'i yeniden etkinleştirir.
	 *
	 * @param string[]|null $eventTypes
	 * @return array<string, mixed> `endpoint`
	 */
	public function updateEndpoint(string $id, ?string $url = null, ?array $eventTypes = null, ?string $description = null, ?bool $enabled = null): array
	{
		$body = Query::present([
			'url' => $url,
			'event_types' => $eventTypes === null ? null : array_values($eventTypes),
			'description' => $description,
			'enabled' => $enabled,
		]);

		return $this->call('update_endpoint', 'PATCH', '/webhooks/endpoints/' . $this->segment($id), body: $body === [] ? new \stdClass() : $body);
	}

	/**
	 * Endpoint'i siler; teslim kayıtları saklanır (`DELETE /webhooks/endpoints/{id}`).
	 *
	 * @return array<string, mixed>
	 */
	public function deleteEndpoint(string $id): array
	{
		return $this->call('delete_endpoint', 'DELETE', '/webhooks/endpoints/' . $this->segment($id));
	}

	/**
	 * Yeni imza anahtarı üretir; eskisi hemen geçersiz olur (`POST /webhooks/endpoints/{id}/rotate-secret`).
	 *
	 * @return array<string, mixed> `endpoint` (yeni `secret` ile)
	 */
	public function rotateSecret(string $id): array
	{
		return $this->call('rotate_secret', 'POST', '/webhooks/endpoints/' . $this->segment($id) . '/rotate-secret');
	}

	/**
	 * Yalnızca bu endpoint'e `webhook.test` olayı kuyruğa alır (`POST /webhooks/endpoints/{id}/test`).
	 *
	 * @return array<string, mixed> `delivery_id`
	 */
	public function testEndpoint(string $id): array
	{
		return $this->call('test_endpoint', 'POST', '/webhooks/endpoints/' . $this->segment($id) . '/test');
	}

	/**
	 * Endpoint'in teslim kayıtları, yeni önce (`GET /webhooks/endpoints/{id}/deliveries`).
	 *
	 * @param string|null $status `pending` | `succeeded` | `failed`
	 * @return array<string, mixed> `deliveries[]`, `next_cursor`
	 */
	public function listDeliveries(string $id, ?string $status = null, ?int $limit = null, ?string $cursor = null): array
	{
		return $this->call('list_deliveries', 'GET', '/webhooks/endpoints/' . $this->segment($id) . '/deliveries', Query::present([
			'status' => $status,
			'limit' => $limit,
			'cursor' => $cursor,
		]));
	}

	/**
	 * `listDeliveries`'i sayfalar arasında teslim teslim dolaşır.
	 *
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterateDeliveries(string $id, ?string $status = null, ?int $limit = null, ?string $cursor = null): \Generator
	{
		yield from Query::paginate(fn (?string $next) => $this->listDeliveries($id, $status, $limit, $next), 'deliveries', $cursor);
	}

	/**
	 * Tek teslim kaydı; gönderilen olay zarfını `payload` olarak içerir (`GET /webhooks/deliveries/{id}`).
	 *
	 * @return array<string, mixed> `delivery`
	 */
	public function getDelivery(string $id): array
	{
		return $this->call('get_delivery', 'GET', '/webhooks/deliveries/' . $this->segment($id));
	}

	/**
	 * Başarısız (`failed`) bir teslimi sayacı sıfırlayarak yeniden kuyruğa alır (`POST /webhooks/deliveries/{id}/retry`).
	 *
	 * @return array<string, mixed>
	 */
	public function retryDelivery(string $id): array
	{
		return $this->call('retry_delivery', 'POST', '/webhooks/deliveries/' . $this->segment($id) . '/retry');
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
		if ($timestamp === null || $signature === null || preg_match('/^\d+$/', $timestamp) !== 1) {
			return false;
		}

		if (abs(($nowSec ?? time()) - (int) $timestamp) > $toleranceSec) {
			return false;
		}

		$expected = 'v1=' . hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);

		return hash_equals($expected, $signature);
	}

	/**
	 * İmzayı doğrular ve olay zarfını (`id`, `type`, `created_at`, `data`) döner; imza geçersizse ya da
	 * gövde JSON nesnesi değilse `WebhookSignatureException` fırlatır.
	 *
	 * @param array<string, string|string[]|null> $headers
	 * @return array<string, mixed>
	 */
	public static function constructEvent(string $rawBody, array $headers, string $secret, int $toleranceSec = self::SIGNATURE_TOLERANCE_SEC, ?int $nowSec = null): array
	{
		if (!self::verifySignature($rawBody, $headers, $secret, $toleranceSec, $nowSec)) {
			throw new WebhookSignatureException('Invalid webhook signature.');
		}

		$event = json_decode($rawBody, true);
		if (!is_array($event)) {
			throw new WebhookSignatureException('The webhook body is not a JSON object.');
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
