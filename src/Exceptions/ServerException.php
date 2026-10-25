<?php

namespace ClearanceRest\Exceptions;

/** Sunucu tarafı hata (HTTP 5xx: `internal_error`, `upstream_error`, ...). */
class ServerException extends ApiException
{
}
