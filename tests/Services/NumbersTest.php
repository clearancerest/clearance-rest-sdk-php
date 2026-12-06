<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Exceptions\WaitTimeoutException;
use ClearanceRest\Tests\Support\Sandbox;
use PHPUnit\Framework\TestCase;

final class NumbersTest extends TestCase
{
	public function testCatalogCountries(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'countries' => [ [ 'code' => 'US', 'name' => 'United States' ] ] ]) ]);

		$result = $sandbox->client->numbers->catalogCountries('temporary');

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/catalog/countries?type=temporary', $sandbox->target());
		$this->assertSame('US', $result['countries'][0]['code']);
	}

	public function testCatalogServicesWithAndWithoutCountry(): void
	{
		$sandbox = new Sandbox([ Sandbox::json(), Sandbox::json() ]);

		$sandbox->client->numbers->catalogServices();
		$this->assertSame('/numbers/catalog/services', $sandbox->target());

		$sandbox->client->numbers->catalogServices('US');
		$this->assertSame('/numbers/catalog/services?country=US', $sandbox->target());

		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->numbers->catalogServices('US', q: 'tele');
		$this->assertSame('/numbers/catalog/services?country=US&q=tele', $sandbox->target());
	}

	public function testCatalogOperators(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->numbers->catalogOperators('GB');

		$this->assertSame('/numbers/catalog/operators?country=GB', $sandbox->target());
	}

	public function testCatalogPrices(): void
	{
		$sandbox = new Sandbox([ Sandbox::json(), Sandbox::json() ]);

		$sandbox->client->numbers->catalogPrices('temporary', 'US', service: 'tg');
		$this->assertSame('/numbers/catalog/prices?type=temporary&country=US&service=tg', $sandbox->target());

		$sandbox->client->numbers->catalogPrices('monthly', 'US', lineType: 'toll_free');
		$this->assertSame('/numbers/catalog/prices?type=monthly&country=US&line_type=toll_free', $sandbox->target());
	}

	public function testCatalogAvailable(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->numbers->catalogAvailable('US', lineType: 'mobile', areaCode: '415', contains: '77', mms: true, voice: false);

		$this->assertSame('/numbers/catalog/available?country=US&line_type=mobile&area_code=415&contains=77&mms=true&voice=false', $sandbox->target());
	}

	public function testRentTemporary(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'item' => [ 'id' => 'n1' ], 'price' => 0.2, 'balance' => 9.8 ]) ]);

		$result = $sandbox->client->numbers->rent(type: 'temporary', country: 'US', service: 'tg', operator: 'any', maxPrice: 0.5, metadata: [ 'order' => 'o1' ]);

		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/rent', $sandbox->target());
		$this->assertSame('application/json', $sandbox->request()->getHeaderLine('Content-Type'));
		$this->assertEquals((object) [
			'type' => 'temporary',
			'country' => 'US',
			'service' => 'tg',
			'operator' => 'any',
			'max_price' => 0.5,
			'metadata' => (object) [ 'order' => 'o1' ],
		], $sandbox->body());
		$this->assertSame('n1', $result['item']['id']);
		$this->assertSame(9.8, $result['balance']);
		$this->assertFalse($sandbox->request()->hasHeader('X-Service-Timeout'));
	}

	public function testRentMonthlyOmitsUnsetFieldsAndSendsEmptyMetadataAsObject(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->numbers->rent(type: 'monthly', country: 'US', phoneNumber: '+14155550100', lineType: 'local', metadata: []);

		$this->assertSame('{"type":"monthly","country":"US","phone_number":"+14155550100","line_type":"local","metadata":{}}', (string) $sandbox->request()->getBody());
	}

	public function testListItemsFilters(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->numbers->listItems(
			status: [ 'ACTIVE', 'OFFLINE' ],
			type: 'temporary',
			capability: [ 'sms', 'voice' ],
			phoneNumber: '+14155550100',
			metadata: [ 'owner_id' => 'org_1' ],
			metadataAbsent: [ 'a', 'b' ],
			limit: 10,
			cursor: 'c1',
		);

		$this->assertSame(
			'/numbers/items?status=ACTIVE%2COFFLINE&type=temporary&capability=sms%2Cvoice&phone_number=%2B14155550100&limit=10&cursor=c1&metadata.owner_id=org_1&metadata_absent=a%2Cb',
			$sandbox->target(),
		);
	}

	public function testIterateItemsFollowsCursors(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json([ 'success' => true, 'items' => [ [ 'id' => 'a' ], [ 'id' => 'b' ] ], 'next_cursor' => 'c2' ]),
			Sandbox::json([ 'success' => true, 'items' => [ [ 'id' => 'c' ] ], 'next_cursor' => null ]),
		]);

		$ids = [];
		foreach ($sandbox->client->numbers->iterateItems(status: 'ACTIVE', limit: 2) as $item) {
			$ids[] = $item['id'];
		}

		$this->assertSame([ 'a', 'b', 'c' ], $ids);
		$this->assertSame(2, $sandbox->count());
		$this->assertSame('/numbers/items?status=ACTIVE&limit=2', $sandbox->target(0));
		$this->assertSame('/numbers/items?status=ACTIVE&limit=2&cursor=c2', $sandbox->target(1));
	}

	public function testGetItemEncodesId(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->numbers->getItem('n/1');

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/items/n%2F1', $sandbox->request()->getUri()->getPath());
	}

	public function testEmptyIdIsRejectedBeforeSending(): void
	{
		$sandbox = new Sandbox();

		$this->expectException(\InvalidArgumentException::class);
		try {
			$sandbox->client->numbers->getItem('');
		} finally {
			$this->assertSame(0, $sandbox->count());
		}
	}

	public function testUpdateItemMetadataSendsMergePatchAndIfMatch(): void
	{
		$sandbox = new Sandbox([ Sandbox::json(), Sandbox::json(), Sandbox::json() ]);

		$sandbox->client->numbers->updateItemMetadata('n1', [ 'owner' => 'x', 'old' => null ], ifMatch: 3);
		$this->assertSame('PATCH', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/items/n1', $sandbox->target());
		$this->assertSame('"3"', $sandbox->request()->getHeaderLine('If-Match'));
		$this->assertSame('{"metadata":{"owner":"x","old":null}}', (string) $sandbox->request()->getBody());

		$sandbox->client->numbers->updateItemMetadata('n1', [], ifMatch: '*');
		$this->assertSame('*', $sandbox->request()->getHeaderLine('If-Match'));
		$this->assertSame('{"metadata":{}}', (string) $sandbox->request()->getBody());

		$sandbox->client->numbers->updateItemMetadata('n1', [ 'a' => 1 ]);
		$this->assertFalse($sandbox->request()->hasHeader('If-Match'));
	}

	public function testReleaseAndResend(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'item' => [], 'refunded' => 0.2 ]), Sandbox::json() ]);

		$released = $sandbox->client->numbers->releaseItem('n1');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/items/n1/release', $sandbox->target());
		$this->assertSame(0.2, $released['refunded']);

		$sandbox->client->numbers->resendItem('n1');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/items/n1/resend', $sandbox->target());
	}

	public function testWaitForSms(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'code' => '123456', 'from' => 'Svc', 'to' => '+14155550100', 'body' => 'Code 123456', 'message_id' => 'm1', 'received_at' => '2026-10-25T10:00:00.000Z' ]) ]);

		$sms = $sandbox->client->numbers->waitForSms('+14155550100', sender: 'Svc', timestamp: 1_700_000_000, matchRegex: 'Code', codeRegex: '(\d{6})', timeout: 60_000);

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame(
			'/numbers/sms/wait?number=%2B14155550100&sender=Svc&timestamp=1700000000&match_regex=Code&code_regex=%28%5Cd%7B6%7D%29',
			$sandbox->target(),
		);
		$this->assertSame('60000', $sandbox->request()->getHeaderLine('X-Service-Timeout'));
		$this->assertSame('123456', $sms['code']);
	}

	public function testWaitForSmsAcceptsDateTimeAsEpochMilliseconds(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'code' => null, 'from' => 'Svc', 'to' => '+14155550100', 'body' => 'x', 'message_id' => 'm1', 'received_at' => '2026-10-25T10:00:00.000Z' ]) ]);

		$sandbox->client->numbers->waitForSms('+14155550100', timestamp: new \DateTimeImmutable('@1700000000.123'));

		$this->assertSame('/numbers/sms/wait?number=%2B14155550100&timestamp=1700000000123', $sandbox->target());
	}

	public function testWaitForSmsSendsMarkAsRead(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'code' => null, 'from' => 'Svc', 'to' => '+905321112233', 'body' => 'x', 'message_id' => 'm1', 'received_at' => '2026-10-25T10:00:00.000Z', 'mark_as_read' => 'scheduled' ]) ]);

		$sms = $sandbox->client->numbers->waitForSms('+905321112233', markAsRead: true);

		$this->assertSame('/numbers/sms/wait?number=%2B905321112233&mark_as_read=true', $sandbox->target());
		$this->assertSame('scheduled', $sms['mark_as_read']);
	}

	public function testWaitForSmsTimeoutIsHttp200WithWaitTimeoutError(): void
	{
		$sandbox = new Sandbox([ Sandbox::error(200, 'wait_timeout', 'No matching SMS arrived before the timeout.') ]);

		try {
			$sandbox->client->numbers->waitForSms('+14155550100');
			$this->fail('WaitTimeoutException expected.');
		} catch (WaitTimeoutException $e) {
			$this->assertSame(200, $e->getStatus());
			$this->assertSame('wait_timeout', $e->getErrorCode());
		}
	}

	public function testDeviceClaimAndTicket(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json([ 'success' => true, 'token' => 'tok', 'expires_at' => 1, 'qr_payload' => 'clearance-rest-numbers://claim?token=tok', 'apk_url' => 'https://api.example.test/numbers/device/download_apk' ]),
			Sandbox::json([ 'success' => true, 'mobile_claim_ticket' => 'tkt', 'expires_at' => 1, 'ttl_ms' => 60000, 'apk_url' => 'https://api.example.test/numbers/device/download_apk' ]),
		]);

		$claim = $sandbox->client->numbers->deviceClaim('office');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/numbers/device/claim/rest', $sandbox->target());
		$this->assertSame('{"label":"office"}', (string) $sandbox->request()->getBody());
		$this->assertSame('tok', $claim['token']);
		$this->assertStringContainsString('download_apk', $claim['apk_url']);

		$ticket = $sandbox->client->numbers->deviceClaimTicket();
		$this->assertSame('/numbers/device/claim/ticket', $sandbox->target());
		$this->assertSame('{}', (string) $sandbox->request()->getBody());
		$this->assertSame('tkt', $ticket['mobile_claim_ticket']);
	}
}
