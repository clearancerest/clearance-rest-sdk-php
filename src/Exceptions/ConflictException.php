<?php

namespace ClearanceRest\Exceptions;

/** Kaynağın durumu işlemi kabul etmiyor (HTTP 409: `no_numbers_available`, `number_not_active`, `webhook_endpoint_limit`, ...). */
class ConflictException extends ApiException
{
}
