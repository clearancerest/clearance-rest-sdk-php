<?php

namespace ClearanceRest\Exceptions;

/** Erişim reddedildi (HTTP 403: `team_suspended`, `email_not_verified`, `forbidden`, ...). */
class PermissionException extends ApiException
{
}
