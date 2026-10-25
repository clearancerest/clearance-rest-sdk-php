<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Client;
use ClearanceRest\Exceptions\ChallengePreconditionException;
use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/** Envanter listeleme, tekil okuma ve proje kapsamlı metadata (numbers + emails). */
final class InventoryTest extends TestCase
{
	private function json(array $body, int $status = 200): Response
	{
		return new Response($status, [ 'content-type' => 'application/json' ], json_encode($body));
	}

	private function clientWith(RecordingClient $recorder): Client
	{
		return new Client(apiKey: 'cr_live_test', httpClient: $recorder->client);
	}

	public function testNumbersSearchBuildsQuery(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'items' => [], 'next_cursor' => null ]) ]);

		$this->clientWith($recorder)->numbers->search(
			status: [ 'ACTIVE', 'OFFLINE' ],
			numberProvider: 'mobile',
			capability: [ 'sms' ],
			phoneNumber: '+905321112233',
			metadata: [ 'owner_id' => 'org_1', 'tier' => 'gold' ],
			metadataAbsent: [ 'legacy' ],
			limit: 20,
			cursor: 'abc',
		);

		$request = $recorder->lastRequest();
		$this->assertSame('GET', $request->getMethod());
		$this->assertSame('/numbers/items', $request->getUri()->getPath());
		parse_str($request->getUri()->getQuery(), $query);
		$this->assertSame([
			'status' => 'ACTIVE,OFFLINE',
			'number_provider' => 'mobile',
			'capability' => 'sms',
			'phone_number' => '+905321112233',
			'limit' => '20',
			'cursor' => 'abc',
			'metadata_owner_id' => 'org_1',
			'metadata_tier' => 'gold',
			'metadata_absent' => 'legacy',
		], $query);
		$this->assertSame('cr_live_test', $request->getHeaderLine('X-API-Key'));
	}

	public function testNumbersSearchWithoutFiltersSendsNoQuery(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'items' => [], 'next_cursor' => null ]) ]);
		$this->clientWith($recorder)->numbers->search();
		$this->assertSame('', $recorder->lastRequest()->getUri()->getQuery());
	}

	public function testNumbersIterateFollowsCursorAcrossPages(): void
	{
		$recorder = new RecordingClient([
			$this->json([ 'success' => true, 'items' => [ [ 'id' => 'a' ], [ 'id' => 'b' ] ], 'next_cursor' => 'c1' ]),
			$this->json([ 'success' => true, 'items' => [ [ 'id' => 'c' ] ], 'next_cursor' => null ]),
		]);

		$ids = [];
		foreach ($this->clientWith($recorder)->numbers->iterate(status: 'ACTIVE', limit: 2) as $item) {
			$ids[] = $item['id'];
		}

		$this->assertSame([ 'a', 'b', 'c' ], $ids);
		$this->assertCount(2, $recorder->history);
		parse_str($recorder->history[1]['request']->getUri()->getQuery(), $second);
		$this->assertSame('c1', $second['cursor']);
		$this->assertSame('ACTIVE', $second['status']);
	}

	public function testNumbersGetEncodesId(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'item' => [ 'id' => 'n/1', 'version' => 2 ] ]) ]);

		$out = $this->clientWith($recorder)->numbers->get('n/1');

		$this->assertSame('/numbers/items/n%2F1', $recorder->lastRequest()->getUri()->getPath());
		$this->assertSame(2, $out['item']['version']);
	}

	public function testNumbersUpdateMetadataSendsMergePatchAndIfMatch(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'item' => [ 'id' => 'n1', 'version' => 4 ] ]) ]);

		$this->clientWith($recorder)->numbers->updateMetadata('n1', [ 'owner_id' => 'org_2', 'old' => null ], ifMatch: 3);

		$request = $recorder->lastRequest();
		$this->assertSame('PATCH', $request->getMethod());
		$this->assertSame('/numbers/items/n1', $request->getUri()->getPath());
		$this->assertSame('"3"', $request->getHeaderLine('If-Match'));
		$this->assertSame('{"metadata":{"owner_id":"org_2","old":null}}', (string) $request->getBody());
	}

	public function testUpdateMetadataWithoutIfMatchOmitsHeaderAndKeepsEmptyPatchAnObject(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'item' => [] ]), $this->json([ 'success' => true, 'item' => [] ]) ]);
		$client = $this->clientWith($recorder);

		$client->numbers->updateMetadata('n1', []);
		$first = $recorder->history[0]['request'];
		$this->assertFalse($first->hasHeader('If-Match'));
		$this->assertSame('{"metadata":{}}', (string) $first->getBody());

		$client->numbers->updateMetadata('n1', [ 'a' => 1 ], ifMatch: '"7"');
		$this->assertSame('"7"', $recorder->lastRequest()->getHeaderLine('If-Match'));
	}

	public function testPreconditionFailedIsTypedAndCarriesCurrentVersion(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => false, 'error' => 'version mismatch', 'current_version' => 9 ], 412) ]);

		try {
			$this->clientWith($recorder)->numbers->updateMetadata('n1', [ 'a' => 1 ], ifMatch: 1);
			$this->fail('ChallengePreconditionException bekleniyordu');
		} catch (ChallengePreconditionException $e) {
			$this->assertInstanceOf(ChallengeRequestException::class, $e);
			$this->assertSame(9, $e->getCurrentVersion());
			$this->assertSame(412, $e->getStatus());
			$this->assertSame('version mismatch', $e->getMessage());
		}
	}

	public function testMissingIdsThrowWithoutNetwork(): void
	{
		$recorder = new RecordingClient([]);
		$client = $this->clientWith($recorder);

		foreach ([
			fn () => $client->numbers->get(''),
			fn () => $client->numbers->updateMetadata('', [ 'a' => 1 ]),
			fn () => $client->emails->getAccount(''),
			fn () => $client->emails->updateAccountMetadata('', [ 'a' => 1 ]),
		] as $call) {
			try {
				$call();
				$this->fail('ChallengeRequestException bekleniyordu');
			} catch (ChallengeRequestException) {
				$this->addToAssertionCount(1);
			}
		}
		$this->assertCount(0, $recorder->history);
	}

	public function testEmailsSearchAccountsBuildsQuery(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'accounts' => [], 'next_cursor' => null ]) ]);

		$this->clientWith($recorder)->emails->searchAccounts(
			status: 'REAUTH_REQUIRED',
			emailProvider: [ 'gmail', 'outlook' ],
			email: 'a@x.com',
			metadata: [ 'owner_id' => 'org_1' ],
			limit: 5,
		);

		$request = $recorder->lastRequest();
		$this->assertSame('/emails/accounts', $request->getUri()->getPath());
		parse_str($request->getUri()->getQuery(), $query);
		$this->assertSame('REAUTH_REQUIRED', $query['status']);
		$this->assertSame('gmail,outlook', $query['email_provider']);
		$this->assertSame('a@x.com', $query['email']);
		$this->assertSame('org_1', $query['metadata_owner_id']);
	}

	public function testEmailsIterateGetAndUpdate(): void
	{
		$recorder = new RecordingClient([
			$this->json([ 'success' => true, 'accounts' => [ [ 'email' => 'a@x.com' ] ], 'next_cursor' => 'c1' ]),
			$this->json([ 'success' => true, 'accounts' => [ [ 'email' => 'b@x.com' ] ], 'next_cursor' => null ]),
			$this->json([ 'success' => true, 'account' => [ 'email' => 'a@x.com', 'version' => 1 ] ]),
			$this->json([ 'success' => true, 'account' => [ 'email' => 'a@x.com', 'version' => 2 ] ]),
		]);
		$client = $this->clientWith($recorder);

		$emails = [];
		foreach ($client->emails->iterateAccounts(limit: 1) as $account) {
			$emails[] = $account['email'];
		}
		$this->assertSame([ 'a@x.com', 'b@x.com' ], $emails);

		$client->emails->getAccount('a@x.com');
		$this->assertSame('/emails/accounts/a%40x.com', $recorder->lastRequest()->getUri()->getPath());

		$client->emails->updateAccountMetadata('a@x.com', [ 'owner_id' => 'org_2' ], ifMatch: 1);
		$request = $recorder->lastRequest();
		$this->assertSame('PATCH', $request->getMethod());
		$this->assertSame('"1"', $request->getHeaderLine('If-Match'));
		$this->assertSame('{"metadata":{"owner_id":"org_2"}}', (string) $request->getBody());
	}

	public function testExistingProviderAccountsEndpointIsUnchanged(): void
	{
		$recorder = new RecordingClient([ $this->json([ 'success' => true, 'accounts' => [] ]) ]);
		$this->clientWith($recorder)->emails->accounts('gmail');
		$this->assertSame('/emails/gmail/accounts', $recorder->lastRequest()->getUri()->getPath());
	}
}
