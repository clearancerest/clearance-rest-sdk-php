<?php

namespace ClearanceRest\Exceptions;

/**
 * API bir hata zarfı (`{ "success": false, "error": { code, message, details? } }`) ya da
 * 2xx dışı bir durum döndürdü. Alt sınıflar `error.code` ya da HTTP durumuna göre seçilir;
 * ayrıntılar `getErrorCode()`, `getStatus()`, `getDetails()` ve `getBody()` ile okunur.
 */
class ApiException extends ClearanceRestException
{
	/**
	 * @param array<string, mixed> $details `error.details`
	 */
	public function __construct(
		string $message,
		private readonly ?int $status = null,
		private readonly ?string $errorCode = null,
		private readonly array $details = [],
		private readonly mixed $body = null,
	) {
		parent::__construct($message, $status ?? 0);
	}

	/** HTTP durum kodu. */
	public function getStatus(): ?int
	{
		return $this->status;
	}

	/** `error.code` (snake_case); yanıt bir hata zarfı değilse `null`. */
	public function getErrorCode(): ?string
	{
		return $this->errorCode;
	}

	/** @return array<string, mixed> `error.details` */
	public function getDetails(): array
	{
		return $this->details;
	}

	/** Çözülmüş yanıt gövdesi (JSON değilse ham string). */
	public function getBody(): mixed
	{
		return $this->body;
	}
}
