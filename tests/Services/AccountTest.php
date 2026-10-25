<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Tests\Support\Sandbox;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
	public function testBalance(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([
			'success' => true,
			'balance' => 12.5,
			'held' => 0.2,
			'currency' => 'USD',
			'project' => [ 'spent_today' => 1.0, 'spent_this_month' => 4.0, 'daily_limit' => null, 'monthly_limit' => 50.0 ],
			'mcp_token' => null,
		]) ]);

		$balance = $sandbox->client->account->balance();

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/account/balance', $sandbox->target());
		$this->assertSame(12.5, $balance['balance']);
		$this->assertEquals(50, $balance['project']['monthly_limit']);
	}
}
