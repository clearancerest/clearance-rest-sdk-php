<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeProviderException;

/**
 * @internal `Captchas::resolve()`'e özgü kural. Bu sınıf export edilmez —
 * çağıran taraf `instanceof ChallengeProviderException` üzerinden yakalar.
 *
 * Normalize captcha yanıtı `status: 'failed'`: `error.code` sağlayıcının kendi hata
 * kodudur (`ERROR_CAPTCHA_UNSOLVABLE`, `proxy_error`, ...), `captcha_provider` hangi
 * sağlayıcının çözemediğini söyler.
 */
final class CaptchaProviderException extends ChallengeProviderException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		$provider = is_array($body) ? ($body['captcha_provider'] ?? null) : null;
		$error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];

		return new self(
			$error['message'] ?? (($provider ?? 'captcha provider') . ' could not complete the solve'),
			service: 'captchas',
			data: $body,
			provider: $provider,
			providerCode: $error['code'] ?? null,
		);
	}
}
