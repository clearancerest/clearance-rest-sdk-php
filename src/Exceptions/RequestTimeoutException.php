<?php

namespace ClearanceRest\Exceptions;

/**
 * İstemci tarafı süre sınırı doldu: sunucunun bekleme süresi (`X-Service-Timeout`) artı
 * `grace_ms` payı içinde yanıt gelmedi. Sunucunun kendi bekleme zaman aşımı bu hata değildir;
 * o `WaitTimeoutException` (ya da captcha yanıtındaki `status: "timeout"`) olarak gelir.
 */
class RequestTimeoutException extends NetworkException
{
	public function __construct(string $message, private readonly int $waitedMs = 0, ?\Throwable $previous = null)
	{
		parent::__construct($message, $previous);
	}

	/** İstek başlayalı geçen süre (ms). */
	public function getWaitedMs(): int
	{
		return $this->waitedMs;
	}
}
