<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeTimeoutException;

/**
 * @internal `Captchas::resolve()`'e özgü kural. Bu sınıf export edilmez —
 * çağıran taraf `instanceof ChallengeTimeoutException` üzerinden yakalar.
 *
 * Normalize captcha yanıtı `status: 'timeout'` (sunucu `X-Service-Timeout` süresi doldu
 * ya da sağlayıcı kendi zaman aşımını bildirdi).
 */
final class CaptchaTimeoutException extends ChallengeTimeoutException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		return new self(
			'The captcha solve timed out',
			service: 'captchas',
			data: $body,
			waitedMs: is_array($body) ? ($body['waitedMs'] ?? null) : null,
			jobId: is_array($body) ? ($body['jobId'] ?? null) : null,
		);
	}
}
