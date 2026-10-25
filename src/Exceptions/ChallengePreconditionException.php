<?php

namespace ClearanceRest\Exceptions;

/**
 * Koşullu güncelleme reddedildi (HTTP 412): `ifMatch` sürümü kaynağın güncel
 * sürümüyle eşleşmiyor — kaynak başka bir yerden değiştirilmiş. Kaynağı yeniden
 * okuyup (`get` / `getAccount`) işlemi tekrar deneyin. `ChallengeRequestException`'ın
 * alt sınıfıdır; mevcut `catch (ChallengeRequestException)` yakalamaları bunu da kapsar.
 */
class ChallengePreconditionException extends ChallengeRequestException
{
	public function __construct(
		string $message,
		?int $status = 412,
		mixed $data = null,
		?string $service = null,
		protected readonly ?int $currentVersion = null,
	) {
		parent::__construct($message, $status, $data, $service);
	}

	/** Kaynağın güncel metadata sürümü. */
	public function getCurrentVersion(): ?int
	{
		return $this->currentVersion;
	}
}
