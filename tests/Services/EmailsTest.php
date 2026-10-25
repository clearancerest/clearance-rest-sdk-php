<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Exceptions\WaitTimeoutException;
use ClearanceRest\Tests\Support\Sandbox;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class EmailsTest extends TestCase
{
	public function testWaitMapsFiltersAndMarkAsRead(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'id' => 'e1', 'code' => '987654', 'mark_as_read' => 'scheduled', 'price' => 0.01, 'balance' => 9.99 ]) ]);

		$email = $sandbox->client->emails->wait(
			emailAccount: 'me@example.com',
			emailSender: 'noreply@example.com',
			timestamp: '1700000000000',
			matchRegex: 'Your code',
			codeRegex: '(\d{6})',
			markAsRead: true,
			timeout: 45_000,
		);

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame(
			'/emails/wait?email_account=me%40example.com&email_sender=noreply%40example.com&timestamp=1700000000000&match_regex=Your%20code&code_regex=%28%5Cd%7B6%7D%29&mark_as_read=true',
			$sandbox->target(),
		);
		$this->assertSame('45000', $sandbox->request()->getHeaderLine('X-Service-Timeout'));
		$this->assertSame('987654', $email['code']);
		$this->assertSame('scheduled', $email['mark_as_read']);
	}

	public function testWaitWithoutMarkAsReadOmitsParameterAndMarkAsReadFalseIsSent(): void
	{
		$sandbox = new Sandbox([ Sandbox::json(), Sandbox::json() ]);

		$sandbox->client->emails->wait();
		$this->assertSame('/emails/wait', $sandbox->target());
		$this->assertSame('120000', $sandbox->request()->getHeaderLine('X-Service-Timeout'));

		$sandbox->client->emails->wait(markAsRead: false);
		$this->assertSame('/emails/wait?mark_as_read=false', $sandbox->target());
	}

	public function testWaitTimeoutThrowsWaitTimeoutException(): void
	{
		$sandbox = new Sandbox([ Sandbox::error(200, 'wait_timeout', 'No matching email arrived before the timeout.') ]);

		$this->expectException(WaitTimeoutException::class);
		$sandbox->client->emails->wait(emailAccount: 'me@example.com');
	}

	public function testGetAttachmentReturnsRawContent(): void
	{
		$sandbox = new Sandbox([ new Response(200, [ 'Content-Type' => 'application/pdf' ], "%PDF-1.4\x00\x01binary") ]);

		$attachment = $sandbox->client->emails->getAttachment('att/key 1');

		$this->assertSame('/emails/attachments/att%2Fkey%201', $sandbox->request()->getUri()->getPath());
		$this->assertSame("%PDF-1.4\x00\x01binary", $attachment['content']);
		$this->assertSame('application/pdf', $attachment['content_type']);
		$this->assertFalse($sandbox->request()->hasHeader('X-Service-Timeout'));
	}

	public function testGetAttachmentErrorIsTyped(): void
	{
		$sandbox = new Sandbox([ Sandbox::error(404, 'attachment_not_found', 'Attachment not found.') ]);

		$this->expectException(\ClearanceRest\Exceptions\NotFoundException::class);
		$sandbox->client->emails->getAttachment('k');
	}

	public function testListAccountsFilters(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->emails->listAccounts(
			status: [ 'CONNECTED', 'RENEWING' ],
			emailProvider: 'gmail',
			email: 'me@example.com',
			metadata: [ 'owner_id' => 'org_1' ],
			metadataAbsent: 'tag',
			limit: 5,
			cursor: 'c1',
		);

		$this->assertSame(
			'/emails/accounts?status=CONNECTED%2CRENEWING&email_provider=gmail&email=me%40example.com&limit=5&cursor=c1&metadata.owner_id=org_1&metadata_absent=tag',
			$sandbox->target(),
		);
	}

	public function testIterateAccountsFollowsCursors(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json([ 'success' => true, 'accounts' => [ [ 'email' => 'a@x.test' ] ], 'next_cursor' => 'c2' ]),
			Sandbox::json([ 'success' => true, 'accounts' => [ [ 'email' => 'b@x.test' ] ], 'next_cursor' => null ]),
		]);

		$emails = [];
		foreach ($sandbox->client->emails->iterateAccounts(emailProvider: 'outlook') as $account) {
			$emails[] = $account['email'];
		}

		$this->assertSame([ 'a@x.test', 'b@x.test' ], $emails);
		$this->assertSame('/emails/accounts?email_provider=outlook&cursor=c2', $sandbox->target(1));
	}

	public function testGetAccountEncodesEmailInPath(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->emails->getAccount('me+tag@example.com');

		$this->assertSame('/emails/accounts/me%2Btag%40example.com', $sandbox->request()->getUri()->getPath());
	}

	public function testUpdateAccountMetadata(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->emails->updateAccountMetadata('me@example.com', [ 'team' => 'a' ], ifMatch: '"4"');

		$this->assertSame('PATCH', $sandbox->request()->getMethod());
		$this->assertSame('/emails/accounts/me%40example.com', $sandbox->target());
		$this->assertSame('"4"', $sandbox->request()->getHeaderLine('If-Match'));
		$this->assertSame('{"metadata":{"team":"a"}}', (string) $sandbox->request()->getBody());
	}

	public function testDisconnectAccount(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->emails->disconnectAccount('me@example.com');

		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/emails/accounts/me%40example.com/disconnect', $sandbox->target());
	}

	public function testOauthStartAndResult(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'authorize_url' => 'https://accounts.example/consent' ]), Sandbox::json([ 'success' => true, 'status' => 'connected' ]), Sandbox::json() ]);

		$start = $sandbox->client->emails->oauthStart('gmail', 'https://app.example.com/done', 'state-1');
		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/emails/gmail/oauth/start?return_url=https%3A%2F%2Fapp.example.com%2Fdone&client_state=state-1', $sandbox->target());
		$this->assertSame('https://accounts.example/consent', $start['authorize_url']);

		$result = $sandbox->client->emails->oauthResult('outlook', 'tok_1');
		$this->assertSame('/emails/outlook/oauth/result?token=tok_1', $sandbox->target());
		$this->assertSame('connected', $result['status']);

		$sandbox->client->emails->oauthStart('outlook', 'https://app.example.com/done');
		$this->assertSame('/emails/outlook/oauth/start?return_url=https%3A%2F%2Fapp.example.com%2Fdone', $sandbox->target());
	}

	public function testCloudflareDomainsAndAccounts(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'domains' => [ 'mail.example.com' ] ]), Sandbox::json([ 'success' => true, 'account' => [ 'email' => 'a@mail.example.com' ] ], 201) ]);

		$domains = $sandbox->client->emails->cloudflareDomains();
		$this->assertSame('/emails/cloudflare/domains', $sandbox->target());
		$this->assertSame([ 'mail.example.com' ], $domains['domains']);

		$created = $sandbox->client->emails->createCloudflareAccount('a@mail.example.com');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/emails/cloudflare/accounts', $sandbox->target());
		$this->assertSame('{"email":"a@mail.example.com"}', (string) $sandbox->request()->getBody());
		$this->assertSame('a@mail.example.com', $created['account']['email']);
	}

	public function testCreateAuthLink(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'id' => 'l1', 'url' => 'https://links.example/tok' ], 201), Sandbox::json([ 'success' => true ], 201) ]);

		$link = $sandbox->client->emails->createAuthLink(
			expiresIn: 3600,
			maxUses: 0,
			providers: [ 'gmail' ],
			locale: 'tr',
			returnUrl: 'https://app.example.com/done',
			metadata: [ 'customer' => 'c1' ],
			branding: [ 'name' => 'Acme', 'primary_color' => '#112233' ],
		);

		$this->assertSame('POST', $sandbox->request(0)->getMethod());
		$this->assertSame('/emails/auth-links', $sandbox->target(0));
		$this->assertEquals((object) [
			'expires_in' => 3600,
			'max_uses' => 0,
			'providers' => [ 'gmail' ],
			'locale' => 'tr',
			'return_url' => 'https://app.example.com/done',
			'metadata' => (object) [ 'customer' => 'c1' ],
			'branding' => (object) [ 'name' => 'Acme', 'primary_color' => '#112233' ],
		], $sandbox->body(0));
		$this->assertSame('l1', $link['id']);

		$sandbox->client->emails->createAuthLink();
		$this->assertSame('{}', (string) $sandbox->request()->getBody());
	}

	public function testListIterateGetAndRevokeAuthLinks(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json(),
			Sandbox::json([ 'success' => true, 'links' => [ [ 'id' => 'l1' ] ], 'next_cursor' => 'c2' ]),
			Sandbox::json([ 'success' => true, 'links' => [ [ 'id' => 'l2' ] ], 'next_cursor' => null ]),
			Sandbox::json([ 'success' => true, 'id' => 'l1', 'uses' => [] ]),
			Sandbox::json([ 'success' => true, 'id' => 'l1', 'status' => 'revoked' ]),
		]);

		$sandbox->client->emails->listAuthLinks(status: [ 'active', 'expired' ], limit: 20, cursor: 'c0');
		$this->assertSame('/emails/auth-links?status=active%2Cexpired&limit=20&cursor=c0', $sandbox->target());

		$ids = [];
		foreach ($sandbox->client->emails->iterateAuthLinks(status: 'active') as $link) {
			$ids[] = $link['id'];
		}
		$this->assertSame([ 'l1', 'l2' ], $ids);
		$this->assertSame('/emails/auth-links?status=active&cursor=c2', $sandbox->target());

		$sandbox->client->emails->getAuthLink('l1');
		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/emails/auth-links/l1', $sandbox->target());

		$revoked = $sandbox->client->emails->revokeAuthLink('l1');
		$this->assertSame('DELETE', $sandbox->request()->getMethod());
		$this->assertSame('/emails/auth-links/l1', $sandbox->target());
		$this->assertSame('revoked', $revoked['status']);
	}
}
