<?php

namespace ClearanceRest\Services;

/**
 * Captchalar (`/captchas`): çözüm ve desteklenen tipler.
 */
final class Captchas extends Service
{
	protected const SERVICE = 'captchas';

	/**
	 * Bir captcha'yı çözer ve sonuç gelene kadar bekler (`POST /captchas/resolve`).
	 *
	 * Yanıt HTTP 200'dür ve kendi `status` alanını taşır: `solved` (`solution` dolu, ücretlendirilir),
	 * `failed` (`error: { code, message }`) ya da `timeout` (bekleme süresi doldu); son ikisi
	 * ücretsizdir ve istisna fırlatılmaz (çözücünün çözümü tipin sözleşmesine uymazsa `failed` ve
	 * `error.code: invalid_solution`).
	 *
	 * Ücret çözümün gerçek maliyetine göre tipin fiyat aralığında belirlenir (`price`, `captchas->types()` içindeki
	 * `price.min_per_1000` – `price.max_per_1000` arası); istek kabulünde aralığın üst sınırının tek çözüm karşılığı
	 * bakiyede tutulur (yetmezse `InsufficientBalanceException`, `details.required` tutulan tutardır) ve fark çözümden
	 * sonra iade edilir. `timeout` en az 10000 ms olmalıdır; daha kısası `ValidationException` (`error.code:
	 * invalid_service_timeout`, `details.min_ms`) fırlatır.
	 *
	 * Geçersiz alan `ValidationException`, çözücü yoksa `ProviderUnavailableException`, hiçbir çözücü tipin fiyat
	 * aralığında çözemiyorsa `PriceLimitExceededException` fırlar.
	 *
	 * ```php
	 * $result = $client->captchas->resolve('turnstile', [
	 *     'website_url' => 'https://example.com',
	 *     'website_key' => '0x4AAA...',
	 * ]);
	 * if ($result['status'] === 'solved') { $token = $result['solution']['token']; }
	 * ```
	 *
	 * @param string $type captcha tipi (`captchas->types()` listesi)
	 * @param array<string, mixed> $fields tipe özgü alanlar (`website_url`, `website_key`, `proxy`, ...); bilinmeyen alan reddedilir
	 * @param string|null $mode `browser` (yalnızca `hcaptcha`): gerçek tarayıcıda çözer
	 * @param int|null $timeout bekleme süresi (ms, en az 10000); yoksa istemcinin `timeout` değeri
	 * @return array<string, mixed> `job_id`, `type`, `mode`, `status`, `solution`, `error`, `waited_ms`, `price`, `balance`
	 */
	public function resolve(string $type, array $fields = [], ?string $mode = null, ?int $timeout = null): array
	{
		$body = [ 'type' => $type ] + $fields;
		if ($mode !== null) {
			$body['mode'] = $mode;
		}

		return $this->call('resolve', 'POST', '/captchas/resolve', body: $body, waits: true, timeout: $timeout);
	}

	/**
	 * Desteklenen captcha tipleri, alanları, çözüm alanları ve 1000 çözümün fiyat aralığı (`GET /captchas/types`).
	 *
	 * @return array<string, mixed> `types[]: { type, description, fields, solution_fields, modes, price }`; `price` `{ min_per_1000, max_per_1000 }` ya da fiyatsız tipte `null`
	 */
	public function types(): array
	{
		return $this->call('types', 'GET', '/captchas/types');
	}
}
