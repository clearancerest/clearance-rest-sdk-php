<?php

namespace ClearanceRest\Services;

use ClearanceRest\Exceptions\Internal\CaptchaNoResultException;
use ClearanceRest\Exceptions\Internal\CaptchaProviderException;
use ClearanceRest\Exceptions\Internal\CaptchaTimeoutException;
use ClearanceRest\Transport;

final class Captchas
{
	public function __construct(
		private readonly Transport $transport,
		private readonly string $baseUrl,
	) {
	}

	/**
	 * Normalize çözüm değeri: token üreten tiplerde `solution.token`, görsel tanımada
	 * `solution.text`; yapısal çözümlerde (geetest, cookies, coordinates) null —
	 * `$data['solution']`'ı doğrudan oku.
	 */
	public static function solutionValue(mixed $data): mixed
	{
		$solution = is_array($data) ? ($data['solution'] ?? null) : null;

		return is_array($solution) ? ($solution['token'] ?? $solution['text'] ?? null) : null;
	}

	/**
	 * Captcha çözüm isteği gönderir ve çözüm gelene kadar bekler.
	 *
	 * Yanıt sağlayıcıdan bağımsızdır: `{ jobId, waitedMs, captcha_type, captcha_provider, status,
	 * solution }`. Başarılıysa bu diziyi döner; normalize token/metin için
	 * {@see self::solutionValue()} kullanılır. Başarısız her sonuçta tipli bir exception fırlatır:
	 *   `ChallengeTimeoutException`   — süre doldu (sunucu/istemci deadline veya `status: 'timeout'`)
	 *   `ChallengeProviderException`  — sağlayıcı hata döndürdü / çözemedi (`getProvider()`, `getProviderCode()` = `error.code`)
	 *   `ChallengeNoResultException`  — yanıt geldi ama `solution` yok
	 *   `ChallengeRequestException`   — geçersiz istek (HTTP 4xx: eksik/tanımsız alan, desteklenmeyen tip/sağlayıcı)
	 *
	 * @param string $captchaType `recaptcha_v2`, `turnstile`, `hcaptcha`, `image_to_text`, ... (zorunlu)
	 * @param array<string, mixed> $params tipe özel contract alanları (`websiteUrl`/`website_url`,
	 *   `websiteKey`, `proxy`, `userAgent`, `image`, `minScore`, ...; bkz. captchas API.md). camelCase
	 *   anahtarlar snake_case'e çevrilir.
	 * @param string|null $captchaProvider `capsolver` | `2captcha` | `nonecap` | `nonecap-browser`;
	 *   verilmezse projenin tip varsayılanı, o da yoksa otomatik seçim
	 * @return array<string, mixed>
	 */
	public function resolve(string $captchaType, array $params = [], ?string $captchaProvider = null, ?int $timeout = null): array
	{
		$url = Transport::buildUrl($this->baseUrl, '/resolve');

		$body = [ 'captcha_type' => $captchaType ];
		if ($captchaProvider !== null) {
			$body['captcha_provider'] = $captchaProvider;
		}
		foreach ($params as $key => $value) {
			$body[strtolower((string) preg_replace('/[A-Z]/', '_$0', (string) $key))] = $value;
		}

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => $body,
			'timeout' => $timeout,
			'service' => 'captchas',
			'labels' => [ 'op' => 'captchas.resolve', 'captcha_type' => $captchaType, 'captcha_provider' => $captchaProvider ],
			'meta' => [ 'captcha_type' => $captchaType, 'captcha_provider' => $captchaProvider ],
			'rules' => [
				[ static fn ($d) => is_array($d) && ($d['status'] ?? null) === 'timeout', CaptchaTimeoutException::class ],
				[ static fn ($d) => is_array($d) && ($d['status'] ?? null) === 'failed', CaptchaProviderException::class ],
				[ static fn ($d) => is_array($d) && ($d['status'] ?? null) === 'solved' && !empty($d['solution']), 'ok' ],
				[ static fn () => true, CaptchaNoResultException::class ],
			],
		]);
	}
}
