<?php

namespace ClearanceRest\Exceptions;

/** API anahtarı yok ya da geçersiz (HTTP 401: `missing_api_key`, `invalid_api_key`). */
class AuthenticationException extends ApiException
{
}
