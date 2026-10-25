<?php

namespace ClearanceRest\Exceptions;

/**
 * SDK hata hiyerarşisinin soyut tabanı. Her servis çağrısının fırlattığı hata
 * bundan türer — çağıran taraf `instanceof ChallengeException` ile hepsini tek
 * şemsiye altında yakalayabilir.
 */
class ChallengeException extends \RuntimeException
{
	public function __construct(
		string $message,
		protected readonly ?int $status = null,
		protected readonly mixed $data = null,
		protected readonly ?string $service = null,
	) {
		parent::__construct($message);
	}

	/** HTTP durum kodu (varsa). */
	public function getStatus(): ?int
	{
		return $this->status;
	}

	/** Servisten dönen ham yanıt gövdesi (varsa). */
	public function getData(): mixed
	{
		return $this->data;
	}

	/** 'captchas' | 'emails' | 'numbers' */
	public function getService(): ?string
	{
		return $this->service;
	}
}
