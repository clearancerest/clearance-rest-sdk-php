<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeNoResultException;

/**
 * @internal `Captchas::resolve()`'e özgü catch-all kural. Bu sınıf export
 * edilmez — çağıran taraf `instanceof ChallengeNoResultException` üzerinden
 * yakalar.
 *
 * Captcha yanıtı geldi ama `status: 'solved'` + `solution` yok.
 */
final class CaptchaNoResultException extends ChallengeNoResultException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		return new self('the captcha response has no solution', service: 'captchas', data: $body);
	}
}
