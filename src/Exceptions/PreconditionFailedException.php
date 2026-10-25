<?php

namespace ClearanceRest\Exceptions;

/**
 * Koşullu güncelleme reddedildi (HTTP 412 `metadata_version_mismatch`): `ifMatch` sürümü
 * kaynağın güncel metadata sürümüyle eşleşmiyor. Kaynağı yeniden okuyup işlemi tekrar deneyin.
 */
class PreconditionFailedException extends ApiException
{
	/** Kaynağın güncel metadata sürümü (`error.details.current_version`). */
	public function getCurrentVersion(): ?int
	{
		$version = $this->getDetails()['current_version'] ?? null;

		return is_numeric($version) ? (int) $version : null;
	}
}
