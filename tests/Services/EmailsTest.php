<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Client;
use ClearanceRest\Exceptions\ChallengeNoResultException;
use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class EmailsTest extends TestCase
{
	private function clientWith(RecordingClient $recorder): Client
	{
		return new Client(apiKey: 'cr_live_test', httpClient: $recorder->client);
	}

	public function testWaitSendsQueryParams(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'code' => null ])),
		]);

		$this->clientWith($recorder)->emails->wait(
			emailAccount: 'a@b.com',
			emailSender: 'donotreply@vfshelpline.com',
			requireCode: false,
		);

		$request = $recorder->lastRequest();
		$this->assertSame('/emails/get-email', $request->getUri()->getPath());
		parse_str($request->getUri()->getQuery(), $query);
		$this->assertSame('a@b.com', $query['email_account']);
		$this->assertSame('donotreply@vfshelpline.com', $query['email_sender']);
	}

	public function testWaitRequiresCodeByDefaultAndThrowsWhenMissing(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'code' => null ])),
		]);

		$this->expectException(ChallengeNoResultException::class);
		$this->clientWith($recorder)->emails->wait(codeRegex: '\\d{6}');
	}

	public function testWaitAllowsMissingCodeWhenNotRequired(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'code' => null ])),
		]);

		$out = $this->clientWith($recorder)->emails->wait(codeRegex: '\\d{6}', requireCode: false);

		$this->assertNull($out['code']);
	}

	public function testOauthStartBuildsAuthorizeUrl(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth' ])),
		]);

		$out = $this->clientWith($recorder)->emails->oauthStart('gmail', 'https://panel.example/callback', 'state-1');

		$this->assertSame('https://accounts.google.com/o/oauth2/v2/auth', $out['authorize_url']);
		$request = $recorder->lastRequest();
		$this->assertSame('/emails/gmail/oauth/start', $request->getUri()->getPath());
		parse_str($request->getUri()->getQuery(), $query);
		$this->assertSame('state-1', $query['client_state']);
	}

	public function testUnknownProviderThrowsBeforeAnyRequest(): void
	{
		$recorder = new RecordingClient([]);

		$this->expectException(ChallengeRequestException::class);
		$this->clientWith($recorder)->emails->accounts('yahoo');
	}

	public function testAccountsListsForProvider(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'accounts' => [ [ 'email' => 'a@b.com' ] ] ])),
		]);

		$out = $this->clientWith($recorder)->emails->accounts('outlook');

		$this->assertSame('a@b.com', $out['accounts'][0]['email']);
		$this->assertSame('/emails/outlook/accounts', $recorder->lastRequest()->getUri()->getPath());
	}

	public function testDisconnectSendsEmailInBody(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true ])),
		]);

		$this->clientWith($recorder)->emails->disconnect('gmail', 'a@b.com');

		$request = $recorder->lastRequest();
		$this->assertSame('POST', $request->getMethod());
		$this->assertSame('/emails/gmail/accounts/disconnect', $request->getUri()->getPath());
		$this->assertSame([ 'email' => 'a@b.com' ], json_decode((string) $request->getBody(), true));
	}

	public function testDisconnectMissingAccountThrows404(): void
	{
		$recorder = new RecordingClient([
			new Response(404, [], json_encode([ 'success' => false, 'error' => 'account not found' ])),
		]);

		try {
			$this->clientWith($recorder)->emails->disconnect('gmail', 'nope@b.com');
			$this->fail('exception bekleniyordu');
		} catch (ChallengeRequestException $e) {
			$this->assertSame(404, $e->getStatus());
		}
	}
	public function testDisconnectAcceptsCloudflareAndRejectsUnknownProviders(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true ])),
		]);
		$emails = $this->clientWith($recorder)->emails;

		$emails->disconnect('cloudflare', 'a@b.com');
		$this->assertSame('/emails/cloudflare/accounts/disconnect', $recorder->lastRequest()->getUri()->getPath());

		$this->expectException(ChallengeRequestException::class);
		$emails->disconnect('yahoo', 'a@b.com');
	}

	public function testListCloudflareDomainsGetsDomains(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'success' => true, 'domains' => [ 'a.com', 'b.com' ] ])),
		]);

		$out = $this->clientWith($recorder)->emails->listCloudflareDomains();

		$request = $recorder->lastRequest();
		$this->assertSame([ 'a.com', 'b.com' ], $out['domains']);
		$this->assertSame('GET', $request->getMethod());
		$this->assertSame('/emails/cloudflare/domains', $request->getUri()->getPath());
	}

	public function testAddCloudflareAddressPostsEmail(): void
	{
		$recorder = new RecordingClient([
			new Response(201, [], json_encode([ 'success' => true, 'account' => [ 'email' => 'a@b.com', 'email_provider' => 'cloudflare' ] ])),
		]);

		$out = $this->clientWith($recorder)->emails->addCloudflareAddress('a@b.com');

		$request = $recorder->lastRequest();
		$this->assertSame('cloudflare', $out['account']['email_provider']);
		$this->assertSame('POST', $request->getMethod());
		$this->assertSame('/emails/cloudflare/accounts', $request->getUri()->getPath());
		$this->assertSame([ 'email' => 'a@b.com' ], json_decode((string) $request->getBody(), true));
	}

	public function testAddCloudflareAddressConflictThrows409(): void
	{
		$recorder = new RecordingClient([
			new Response(409, [], json_encode([ 'success' => false, 'error' => 'email is already registered' ])),
		]);

		try {
			$this->clientWith($recorder)->emails->addCloudflareAddress('a@b.com');
			$this->fail('exception bekleniyordu');
		} catch (ChallengeRequestException $e) {
			$this->assertSame(409, $e->getStatus());
		}
	}
}
