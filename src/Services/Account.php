<?php

namespace ClearanceRest\Services;

/**
 * Hesap (`/account`): bakiye ve harcama.
 */
final class Account extends Service
{
	protected const SERVICE = 'account';

	/**
	 * Takım bakiyesi, projenin bugünkü ve bu ayki (UTC) harcaması ve harcama limitleri
	 * (`GET /account/balance`).
	 *
	 * @return array<string, mixed> `balance`, `held`, `currency`, `project: { spent_today, spent_this_week, spent_this_month, daily_limit, weekly_limit, monthly_limit }`, `mcp_token`
	 */
	public function balance(): array
	{
		return $this->call('balance', 'GET', '/account/balance');
	}
}
