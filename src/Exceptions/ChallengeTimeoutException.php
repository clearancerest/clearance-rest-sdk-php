<?php

namespace ClearanceRest\Exceptions;

/** Süre doldu, beklenen şey hiç gelmedi. */
class ChallengeTimeoutException extends ChallengeException
{
	public function __construct(
		string $message,
		?int $status = null,
		mixed $data = null,
		?string $service = null,
		protected readonly ?int $waitedMs = null,
		protected readonly mixed $jobId = null,
	) {
		parent::__construct($message, $status, $data, $service);
	}

	public function getWaitedMs(): ?int
	{
		return $this->waitedMs;
	}

	public function getJobId(): mixed
	{
		return $this->jobId;
	}
}
