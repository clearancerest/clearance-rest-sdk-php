<?php

namespace ClearanceRest\Tests\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;

/**
 * Testlerde gerçek ağ isteği atmadan `Transport`'un ürettiği isteği (method,
 * URL, header, body) gözlemlemek için kullanılan bir Guzzle client'ı.
 */
final class RecordingClient
{
	/** @var array<int, array{request: RequestInterface, response?: mixed, error?: \Throwable}> */
	public array $history = [];

	public readonly Client $client;

	/**
	 * @param array<int, \GuzzleHttp\Psr7\Response|\Throwable> $responses sırayla döndürülecek yanıtlar/exception'lar
	 */
	public function __construct(array $responses)
	{
		$mock = new MockHandler($responses);
		$stack = HandlerStack::create($mock);
		$stack->push(Middleware::history($this->history));

		$this->client = new Client([ 'handler' => $stack ]);
	}

	public function lastRequest(): RequestInterface
	{
		return $this->history[array_key_last($this->history)]['request'];
	}
}
