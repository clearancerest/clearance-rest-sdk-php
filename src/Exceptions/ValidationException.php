<?php

namespace ClearanceRest\Exceptions;

/** İstek geçersiz (HTTP 400): eksik ya da hatalı alan, bilinmeyen alan, geçersiz filtre. `getDetails()` alan ayrıntılarını taşıyabilir. */
class ValidationException extends ApiException
{
}
