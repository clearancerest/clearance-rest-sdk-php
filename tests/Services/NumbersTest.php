<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Client;
use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class NumbersTest extends TestCase
{
	private function clientWith(RecordingClient $recorder, ?string $apiKey = 'cr_live_test'): Client
	{
		return new Client(apiKey: $apiKey, httpClient: $recorder->client);
	}

	public function testRentSendsSnakeCaseBodyAndApiKeyHeader(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'number' => [ 'sid' => 'abc', 'number_provider' => 'herosms' ] ])),
		]);

		$out = $this->clientWith($recorder)->numbers->rent(service: 'afp', country: 6, maxPrice: 0.3);

		$this->assertSame('abc', $out['number']['sid']);
		$request = $recorder->lastRequest();
		$this->assertSame('POST', $request->getMethod());
		$this->assertSame('/numbers/providers/herosms/rent', $request->getUri()->getPath());
		$this->assertSame('cr_live_test', $request->getHeaderLine('X-API-Key'));
		$this->assertSame([ 'service' => 'afp', 'country' => 6, 'max_price' => 0.3 ], json_decode((string) $request->getBody(), true));
	}

	public function testRentRequiresServiceAndCountryForHerosms(): void
	{
		$recorder = new RecordingClient([]);
		$client = $this->clientWith($recorder);

		$this->expectException(ChallengeRequestException::class);
		$client->numbers->rent(country: 6);
	}

	public function testRentRequiresServiceEvenIfCountryGiven(): void
	{
		$recorder = new RecordingClient([]);
		$client = $this->clientWith($recorder);

		$this->expectException(ChallengeRequestException::class);
		$client->numbers->rent(service: 'afp');
	}

	public function testReleaseSendsSid(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true ])) ]);

		$out = $this->clientWith($recorder)->numbers->release('uuid-1');

		$this->assertTrue($out['success']);
		$request = $recorder->lastRequest();
		$this->assertSame('/numbers/release', $request->getUri()->getPath());
		$this->assertSame([ 'sid' => 'uuid-1' ], json_decode((string) $request->getBody(), true));
	}

	public function testListWithSyncTrue(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'numbers' => [ [ 'sid' => 'a', 'number_provider' => 'herosms' ] ] ])),
		]);

		$out = $this->clientWith($recorder)->numbers->list(sync: true);

		$this->assertSame('herosms', $out['numbers'][0]['number_provider']);
		$request = $recorder->lastRequest();
		$this->assertSame('/numbers/list', $request->getUri()->getPath());
		$this->assertSame('sync=true', $request->getUri()->getQuery());
	}

	public function testPricesRequiresCountryAndService(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'prices' => [ 'cost' => 0.2, 'count' => 10 ] ])),
		]);

		$out = $this->clientWith($recorder)->numbers->prices(country: 6, service: 'afp');

		$this->assertSame(10, $out['prices']['count']);
		$query = $recorder->lastRequest()->getUri()->getQuery();
		$this->assertStringContainsString('country=6', $query);
		$this->assertStringContainsString('service=afp', $query);
	}

	public function testRentCheapestCallsPricesThenRentWithoutMaxPrice(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'prices' => [ 'country' => 6, 'service' => 'afp', 'cost' => 0.3, 'count' => 12, 'physicalCount' => 0 ] ])),
			new Response(200, [], json_encode([ 'success' => true, 'number' => [ 'sid' => 'abc', 'number_provider' => 'herosms' ] ])),
		]);

		$out = $this->clientWith($recorder)->numbers->rentCheapest(service: 'afp', country: 6);

		$this->assertSame('abc', $out['number']['sid']);
		$this->assertCount(2, $recorder->history);
		$this->assertSame('/numbers/providers/herosms/prices', $recorder->history[0]['request']->getUri()->getPath());
		$rentRequest = $recorder->history[1]['request'];
		$this->assertSame('/numbers/providers/herosms/rent', $rentRequest->getUri()->getPath());
		$this->assertSame([ 'service' => 'afp', 'country' => 6 ], json_decode((string) $rentRequest->getBody(), true));
	}

	public function testRentCheapestThrowsWhenNoStockWithoutCallingRent(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'prices' => [ 'country' => 6, 'service' => 'afp', 'cost' => 0.3, 'count' => 0, 'physicalCount' => 0 ] ])),
		]);

		try {
			$this->clientWith($recorder)->numbers->rentCheapest(service: 'afp', country: 6);
			$this->fail('exception bekleniyordu');
		} catch (ChallengeRequestException $e) {
			// yalnızca prices çağrısı yapılmış olmalı
			$this->assertCount(1, $recorder->history);
		}
	}

	public function testAvailablesSendsFilters(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'numbers' => [ [ 'phoneNumber' => '+14155550100' ] ] ])),
		]);

		$out = $this->clientWith($recorder)->numbers->availables(country: 'US', sms: true, voice: true);

		$this->assertSame('+14155550100', $out['numbers'][0]['phoneNumber']);
		$request = $recorder->lastRequest();
		$this->assertSame('/numbers/providers/twilio/availables', $request->getUri()->getPath());
		$query = $request->getUri()->getQuery();
		$this->assertStringContainsString('country=US', $query);
		$this->assertStringContainsString('sms=true', $query);
		$this->assertStringContainsString('voice=true', $query);
	}

	public function testOperatorsQueriesHerosmsByDefault(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'operators' => [ '6' => [ 'telkomsel' ] ] ])),
		]);

		$out = $this->clientWith($recorder)->numbers->operators(country: 6);

		$this->assertSame([ 'telkomsel' ], $out['operators']['6']);
		$this->assertSame('/numbers/providers/herosms/operators', $recorder->lastRequest()->getUri()->getPath());
	}

	public function testResendSendsSid(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true ])) ]);

		$out = $this->clientWith($recorder)->numbers->resend('uuid-1');

		$this->assertTrue($out['success']);
		$request = $recorder->lastRequest();
		$this->assertSame('/numbers/providers/herosms/resend', $request->getUri()->getPath());
		$this->assertSame([ 'sid' => 'uuid-1' ], json_decode((string) $request->getBody(), true));
	}

	public function testClaimTokenSendsLabelAndPreview(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'token' => 't-1', 'expires_at' => 1, 'qr_payload' => 'x' ])),
		]);

		$out = $this->clientWith($recorder)->numbers->claimToken(label: 'agency-1', preview: true);

		$this->assertSame('t-1', $out['token']);
		$request = $recorder->lastRequest();
		$this->assertSame('/numbers/providers/mobile/claim/rest', $request->getUri()->getPath());
		$this->assertStringContainsString('preview=true', $request->getUri()->getQuery());
		$this->assertSame([ 'label' => 'agency-1' ], json_decode((string) $request->getBody(), true));
	}

	public function testClaimSocketUrlFetchesTicketAndCarriesOnlyTheTicket(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'mobile_claim_ticket' => 'cst_abc', 'expires_at' => 1, 'ttl_ms' => 60000 ])),
		]);
		$client = new Client(apiKey: 'cr_live_test', numbersUrl: 'https://api.clearance.rest/numbers', httpClient: $recorder->client);

		$url = $client->numbers->claimSocketUrl(label: 'agency-1');

		$request = $recorder->lastRequest();
		$this->assertSame('POST', $request->getMethod());
		$this->assertSame('/numbers/providers/mobile/claim/ticket', $request->getUri()->getPath());
		$this->assertSame('cr_live_test', $request->getHeaderLine('X-API-Key'));
		$this->assertSame([ 'label' => 'agency-1' ], json_decode((string) $request->getBody(), true));
		$this->assertSame('wss://api.clearance.rest/numbers/providers/mobile/claim/socket?mobile_claim_ticket=cst_abc', $url);
		$this->assertStringNotContainsString('api_key', $url);
	}

	public function testDownloadApkUrlBuildsUrlWithoutRequest(): void
	{
		$recorder = new RecordingClient([]);
		$client = new Client(numbersUrl: 'https://api.clearance.rest/numbers', httpClient: $recorder->client);

		$this->assertSame('https://api.clearance.rest/numbers/providers/mobile/download_apk', $client->numbers->downloadApkUrl());
		$this->assertCount(0, $recorder->history);
	}
}
