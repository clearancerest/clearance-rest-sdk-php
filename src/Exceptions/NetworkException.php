<?php

namespace ClearanceRest\Exceptions;

/** İstek sunucuya ulaşamadı ya da yanıt alınamadı (bağlantı hatası, DNS, TLS). */
class NetworkException extends ClearanceRestException
{
	public function __construct(string $message, ?\Throwable $previous = null)
	{
		parent::__construct($message, 0, $previous);
	}
}
