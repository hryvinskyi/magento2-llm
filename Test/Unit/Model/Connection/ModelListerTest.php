<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Connection\ModelLister;
use Hryvinskyi\Llm\Model\Connection\TestRequests;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ExchangeSequence;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpExchangeFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelListing;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use PHPUnit\Framework\TestCase;

/**
 * A listing keeps model names only, once each, in the provider's order, at most 200, over at most five pages,
 * follows only a cursor that is a short token, and a later page that fails keeps what the first pages listed
 */
class ModelListerTest extends TestCase
{
    private const SECONDS = 10;
    private const KEY = 'sk-test-credential-77';

    public function testOnePageIsListed(): void
    {
        $listing = new ModelListing([ModelListing::page(['model-a', 'model-b'])]);
        $transport = new ExchangeSequence([$this->ok()]);

        $run = $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

        self::assertTrue($run['listed']);
        self::assertSame(['model-a', 'model-b'], $run['models']);
        self::assertSame(200, $run['exchange']->getStatus());
        self::assertSame([''], $listing->cursors);
        self::assertCount(1, $transport->sent);
    }

    public function testEveryRequestGoesOverTheTestsConnectionWithTheTestsTimeout(): void
    {
        $connection = $this->connection();
        $listing = new ModelListing([ModelListing::page(['model-a'], 'next'), ModelListing::page(['model-b'])]);
        $transport = new ExchangeSequence([$this->ok()]);

        $this->lister($transport)->list($listing, $connection, self::SECONDS);

        self::assertCount(2, $transport->sent);
        foreach ($transport->sent as $request) {
            self::assertSame($connection, $request->getConnection());
            self::assertSame(self::SECONDS, $request->getTotalSeconds(), 'The protocol asked for 90 seconds.');
            self::assertSame('/v1/models', $request->getPath());
        }
    }

    public function testThreePagesAreFollowedByTheirCursors(): void
    {
        $listing = new ModelListing([
            ModelListing::page(['model-a'], 'cursor-1'),
            ModelListing::page(['model-b'], 'Q3Vyc29y/Mg==+:._-'),
            ModelListing::page(['model-c']),
        ]);

        $run = $this->lister(new ExchangeSequence([$this->ok()]))->list($listing, $this->connection(), self::SECONDS);

        self::assertSame(['model-a', 'model-b', 'model-c'], $run['models']);
        self::assertSame(['', 'cursor-1', 'Q3Vyc29y/Mg==+:._-'], $listing->cursors);
    }

    public function testTheCursorTheProtocolPutInTheQueryIsSent(): void
    {
        $listing = new ModelListing([ModelListing::page(['model-a'], 'cursor-1'), ModelListing::page(['model-b'])]);
        $transport = new ExchangeSequence([$this->ok()]);

        $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

        self::assertSame([], $transport->sent[0]->getQuery());
        self::assertSame(['after' => 'cursor-1'], $transport->sent[1]->getQuery());
    }

    public function testACursorHoldingTheKeyIsRefusedBeforeAnythingIsSentAndEndsTheList(): void
    {
        $listing = new ModelListing([ModelListing::page(['model-a'], self::KEY), ModelListing::page(['model-b'])]);
        $transport = new ExchangeSequence([$this->ok()]);

        $run = $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

        self::assertSame(['model-a'], $run['models']);
        self::assertSame(['', self::KEY], $listing->cursors);
        self::assertCount(1, $transport->sent, 'The request that would carry the key was never sent.');
        self::assertStringNotContainsString(self::KEY, (string) json_encode($transport->sent[0]->getQuery()));
    }

    public function testASixthPageIsNeverRequested(): void
    {
        $pages = [];
        for ($n = 1; $n <= 7; $n++) {
            $pages[] = ModelListing::page(['model-' . $n], 'cursor-' . $n);
        }
        $listing = new ModelListing($pages);
        $transport = new ExchangeSequence([$this->ok()]);

        $run = $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

        self::assertCount(ModelLister::MAX_PAGES, $transport->sent);
        self::assertSame(['model-1', 'model-2', 'model-3', 'model-4', 'model-5'], $run['models']);
    }

    public function testTheListStopsAtTwoHundredIds(): void
    {
        $ids = array_map(static fn (int $n): string => 'model-' . $n, range(1, 250));
        $listing = new ModelListing([ModelListing::page($ids, 'more'), ModelListing::page(['model-extra'])]);
        $transport = new ExchangeSequence([$this->ok()]);

        $run = $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

        self::assertCount(200, $run['models']);
        self::assertSame(array_slice($ids, 0, 200), $run['models']);
        self::assertCount(1, $transport->sent, 'A full list asks for no further page.');
    }

    public function testDuplicatesAreDroppedAndTheProvidersOrderIsKept(): void
    {
        $listing = new ModelListing([
            ModelListing::page(['model-c', 'model-a', 'model-c'], 'next'),
            ModelListing::page(['model-a', 'model-b']),
        ]);

        $run = $this->lister(new ExchangeSequence([$this->ok()]))->list($listing, $this->connection(), self::SECONDS);

        self::assertSame(['model-c', 'model-a', 'model-b'], $run['models']);
    }

    public function testIdsThatAreNotModelNamesAreDropped(): void
    {
        $listing = new ModelListing([ModelListing::page([
            'a model',
            '<script>alert(1)</script>',
            str_repeat('m', 129),
            '',
            42,
            ['nested'],
            null,
            str_repeat('m', 128),
            'org/model-name:latest',
        ])]);

        $run = $this->lister(new ExchangeSequence([$this->ok()]))->list($listing, $this->connection(), self::SECONDS);

        self::assertSame([str_repeat('m', 128), 'org/model-name:latest'], $run['models']);
        foreach ($run['models'] as $model) {
            self::assertMatchesRegularExpression(ProviderInterface::MODEL_PATTERN, $model);
        }
    }

    /**
     * A cursor outside the grammar ends the list with what it has
     */
    public function testACursorBreakingItsGrammarStopsTheList(): void
    {
        foreach (['has space', 'line' . "\n" . 'break', 'semi;colon', '?query=1', str_repeat('c', 513)] as $cursor) {
            $listing = new ModelListing([ModelListing::page(['model-a'], $cursor), ModelListing::page(['model-b'])]);
            $transport = new ExchangeSequence([$this->ok()]);

            $run = $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

            self::assertSame(['model-a'], $run['models'], $cursor);
            self::assertTrue($run['listed']);
            self::assertCount(1, $transport->sent, $cursor);
        }
    }

    public function testAFailingSecondPageKeepsTheFirstPagesIdsAndTheFirstExchange(): void
    {
        $exchanges = new HttpExchangeFactory();
        foreach ([
            'a server error' => $exchanges->delivered(500, 'secret', [], 1, ''),
            'an unauthorised page' => $exchanges->delivered(401, 'secret', [], 1, ''),
            'a timeout' => $exchanges->failed(TransportFailure::Timeout, 1, ''),
        ] as $case => $second) {
            $listing = new ModelListing([ModelListing::page(['model-a'], 'next'), ModelListing::page(['model-b'])]);
            $first = $this->ok();

            $run = $this->lister(new ExchangeSequence([$first, $second]))
                ->list($listing, $this->connection(), self::SECONDS);

            self::assertTrue($run['listed'], $case);
            self::assertSame(['model-a'], $run['models'], $case);
            self::assertSame($first, $run['exchange'], $case);
            self::assertCount(1, $listing->read, 'A failed page is not read: ' . $case);
        }
    }

    public function testAnUnreadableSecondPageKeepsTheFirstPagesIds(): void
    {
        $listing = new ModelListing([ModelListing::page(['model-a'], 'next')]);

        $run = $this->lister(new ExchangeSequence([$this->ok()]))->list($listing, $this->connection(), self::SECONDS);

        self::assertTrue($run['listed']);
        self::assertSame(['model-a'], $run['models']);
    }

    public function testASecondPageWhoseRequestCannotBeBuiltEndsTheList(): void
    {
        $listing = new ModelListing(
            [ModelListing::page(['model-a'], 'a/../b'), ModelListing::page(['model-b'])],
            'a/../b'
        );
        $transport = new ExchangeSequence([$this->ok()]);

        $run = $this->lister($transport)->list($listing, $this->connection(), self::SECONDS);

        self::assertSame(['model-a'], $run['models']);
        self::assertCount(1, $transport->sent);
    }

    public function testAnUnreadableFirstPageListsNothing(): void
    {
        $listing = new ModelListing([]);

        $run = $this->lister(new ExchangeSequence([$this->ok()]))->list($listing, $this->connection(), self::SECONDS);

        self::assertFalse($run['listed']);
        self::assertSame([], $run['models']);
        self::assertSame(200, $run['exchange']->getStatus());
    }

    public function testAFirstPageThatDidNotAnswer2xxIsNotReadAndNotListed(): void
    {
        $exchanges = new HttpExchangeFactory();
        foreach ([
            $exchanges->delivered(404, '{"data":["model-a"]}', [], 1, ''),
            $exchanges->delivered(401, '{"data":["model-a"]}', [], 1, ''),
            $exchanges->failed(TransportFailure::Connect, 1, ''),
        ] as $first) {
            $listing = new ModelListing([ModelListing::page(['model-a'])]);

            $run = $this->lister(new ExchangeSequence([$first]))->list($listing, $this->connection(), self::SECONDS);

            self::assertFalse($run['listed']);
            self::assertSame([], $run['models']);
            self::assertSame($first, $run['exchange']);
            self::assertSame([], $listing->read);
        }
    }

    private function lister(ExchangeSequence $transport): ModelLister
    {
        return new ModelLister($transport, new TestRequests(new HttpRequestFactory()));
    }

    private function ok(): HttpExchangeInterface
    {
        return (new HttpExchangeFactory())->delivered(200, '{"data":[]}', [], 1, '');
    }

    private function connection(): ConnectionInterface
    {
        $provider = (new ProviderFactory())->create(
            'test_provider',
            'Test provider',
            'test_protocol',
            [Ability::Writing],
            'https://api.example.com',
            '',
            true,
            false
        );

        return (new ConnectionFactory())->create($provider, 'https://api.example.com', '', self::KEY);
    }
}
