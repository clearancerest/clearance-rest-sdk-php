<?php

namespace ClearanceRest\Tests\Support;

use ClearanceRest\Client;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Gerçek ağ isteği atmadan `Client`'ın ürettiği istekleri gözlemlemek için: sıralı sahte yanıtlar
 * veren bir Guzzle `MockHandler`'ı ve gönderilen isteklerin geçmişi.
 */
final class Sandbox
{
	/** @var array<int, array{request: RequestInterface, options: array<string, mixed>}> */
	public array $history = [];

	public readonly Client $client;

	/**
	 * @param array<int, Response|\Throwable> $responses sırayla döndürülecek yanıtlar / hatalar
	 * @param array<string, mixed> $options `Client` seçenekleri
	 */
	public function __construct(array $responses = [], array $options = [])
	{
		$stack = HandlerStack::create(new MockHandler($responses));
		$stack->push(Middleware::history($this->history));

		$this->client = new Client($options + [ 'api_key' => 'cr_live_test', 'http_client' => new GuzzleClient([ 'handler' => $stack ]) ]);
	}

	/** @param array<string, mixed> $body */
	public static function json(array $body = [ 'success' => true ], int $status = 200): Response
	{
		return new Response($status, [ 'Content-Type' => 'application/json' ], json_encode($body));
	}

	/** @return array<string, mixed> */
	public static function error(int $status, string $code, string $message = 'Failed.', ?array $details = null): Response
	{
		return self::json([ 'success' => false, 'error' => [ 'code' => $code, 'message' => $message ] + ($details === null ? [] : [ 'details' => $details ]) ], $status);
	}

	public function request(int $index = -1): RequestInterface
	{
		return $this->history[$index < 0 ? array_key_last($this->history) : $index]['request'];
	}

	/** @return array<string, mixed> */
	public function options(int $index = -1): array
	{
		return $this->history[$index < 0 ? array_key_last($this->history) : $index]['options'];
	}

	/** İsteğin JSON gövdesi; gövde yoksa `null`. */
	public function body(int $index = -1): mixed
	{
		$raw = (string) $this->request($index)->getBody();

		return $raw === '' ? null : json_decode($raw);
	}

	/** İsteğin path + query kısmı. */
	public function target(int $index = -1): string
	{
		$uri = $this->request($index)->getUri();

		return $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
	}

	public function count(): int
	{
		return count($this->history);
	}
}
