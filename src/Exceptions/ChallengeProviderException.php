<?php

namespace ClearanceRest\Exceptions;

/** 2captcha/capsolver/nonecap hata döndürdü ya da çözemedi. */
class ChallengeProviderException extends ChallengeException
{
	public function __construct(
		string $message,
		?int $status = null,
		mixed $data = null,
		?string $service = null,
		protected readonly ?string $provider = null,
		protected readonly mixed $providerCode = null,
	) {
		parent::__construct($message, $status, $data, $service);
	}

	public function getProvider(): ?string
	{
		return $this->provider;
	}

	public function getProviderCode(): mixed
	{
		return $this->providerCode;
	}
}
