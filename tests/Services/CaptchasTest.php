<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Client;
use ClearanceRest\Exceptions\ChallengeNoResultException;
use ClearanceRest\Exceptions\ChallengeProviderException;
use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Exceptions\ChallengeTimeoutException;
use ClearanceRest\Services\Captchas;
use ClearanceRest\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CaptchasTest extends TestCase
{
	private function clientWith(RecordingClient $recorder): Client
	{
		return new Client(apiKey: 'cr_live_test', httpClient: $recorder->client);
	}

	public function testResolveSendsCaptchaTypeAndSnakeCaseFieldsInBody(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'status' => 'solved', 'solution' => [ 'token' => 'tok-1' ] ])),
		]);

		$out = $this->clientWith($recorder)->captchas->resolve(
			captchaType: 'turnstile',
			params: [ 'websiteUrl' => 'https://t', 'website_key' => '0x4AAA', 'enterprisePayload' => [ 'sAbc' => 'x' ] ],
			captchaProvider: 'capsolver',
		);

		$this->assertSame('tok-1', Captchas::solutionValue($out));

		$request = $recorder->lastRequest();
		$this->assertSame('POST', $request->getMethod());
		$this->assertSame('/captchas/resolve', $request->getUri()->getPath());
		$this->assertSame([
			'captcha_type' => 'turnstile',
			'captcha_provider' => 'capsolver',
			'website_url' => 'https://t',
			'website_key' => '0x4AAA',
			'enterprise_payload' => [ 'sAbc' => 'x' ],
		], json_decode((string) $request->getBody(), true));
	}

	public function testCaptchaProviderIsOmittedWhenNotGiven(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'status' => 'solved', 'solution' => [ 'text' => 'abc' ] ])),
		]);

		$out = $this->clientWith($recorder)->captchas->resolve(captchaType: 'image_to_text', params: [ 'image' => 'b64' ]);

		$this->assertSame('abc', Captchas::solutionValue($out));
		$body = json_decode((string) $recorder->lastRequest()->getBody(), true);
		$this->assertArrayNotHasKey('captcha_provider', $body);
	}

	public function testSolutionValueReturnsTokenThenTextOtherwiseNull(): void
	{
		$this->assertSame('a', Captchas::solutionValue([ 'solution' => [ 'token' => 'a' ] ]));
		$this->assertSame('c', Captchas::solutionValue([ 'solution' => [ 'text' => 'c' ] ]));
		$this->assertNull(Captchas::solutionValue([ 'solution' => [ 'validate' => 'v' ] ]));
		$this->assertNull(Captchas::solutionValue([ 'token' => 'legacy' ]));
		$this->assertNull(Captchas::solutionValue([]));
		$this->assertNull(Captchas::solutionValue('not-an-array'));
	}

	public function testFailedStatusThrowsChallengeProviderExceptionWithProviderAndErrorCode(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([
				'captcha_provider' => '2captcha',
				'status' => 'failed',
				'error' => [ 'code' => 'ERROR_ZERO_BALANCE', 'message' => 'no balance' ],
			])),
		]);

		try {
			$this->clientWith($recorder)->captchas->resolve(captchaType: 'image_to_text', params: [ 'image' => 'b64' ]);
			$this->fail('exception bekleniyordu');
		} catch (ChallengeProviderException $e) {
			$this->assertSame('2captcha', $e->getProvider());
			$this->assertSame('ERROR_ZERO_BALANCE', $e->getProviderCode());
			$this->assertSame('no balance', $e->getMessage());
		}
	}

	public function testTimeoutStatusThrowsChallengeTimeoutException(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'jobId' => 'j2', 'waitedMs' => 90000, 'status' => 'timeout' ])),
		]);

		try {
			$this->clientWith($recorder)->captchas->resolve(captchaType: 'hcaptcha', params: [ 'websiteUrl' => 'u', 'websiteKey' => 'k' ]);
			$this->fail('exception bekleniyordu');
		} catch (ChallengeTimeoutException $e) {
			$this->assertSame('j2', $e->getJobId());
			$this->assertSame(90000, $e->getWaitedMs());
		}
	}

	public function testSolvedWithoutSolutionThrowsChallengeNoResultException(): void
	{
		$recorder = new RecordingClient([
			new Response(200, [], json_encode([ 'status' => 'solved' ])),
		]);

		$this->expectException(ChallengeNoResultException::class);
		$this->clientWith($recorder)->captchas->resolve(captchaType: 'turnstile', params: [ 'websiteUrl' => 'u', 'websiteKey' => 'k' ]);
	}

	public function testContractViolationThrowsChallengeRequestException(): void
	{
		$recorder = new RecordingClient([
			new Response(400, [], json_encode([ 'success' => false, 'error' => 'website_key is required for turnstile' ])),
		]);

		try {
			$this->clientWith($recorder)->captchas->resolve(captchaType: 'turnstile', params: [ 'websiteUrl' => 'u' ]);
			$this->fail('exception bekleniyordu');
		} catch (ChallengeRequestException $e) {
			$this->assertStringContainsString('website_key is required', $e->getMessage());
		}
	}
}
