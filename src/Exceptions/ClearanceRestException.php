<?php

namespace ClearanceRest\Exceptions;

/**
 * SDK'nın fırlattığı tüm hataların tabanı. `catch (ClearanceRestException)` ağ hatalarını,
 * API hatalarını ve imza doğrulama hatalarını tek yerde yakalar.
 */
class ClearanceRestException extends \RuntimeException
{
}
