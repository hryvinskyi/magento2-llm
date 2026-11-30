<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Controller\Adminhtml\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\AdminSetupWizard\Model\Http\JsonAnswer;
use Hryvinskyi\AdminSetupWizard\Model\Http\JsonBody;
use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Controller\Adminhtml\Wizard\SaveConnection;
use Hryvinskyi\Llm\Controller\Adminhtml\Wizard\Test;
use Hryvinskyi\Llm\Model\Connection\ConnectionTestResult;
use Hryvinskyi\Llm\Model\Connection\RefusalWording;
use Hryvinskyi\Llm\Model\Connection\TestWording;
use Hryvinskyi\Llm\Model\Wizard\ConnectionRequestReader;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSaverInterface;
use Hryvinskyi\Llm\Model\Wizard\TestAnswer;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SectionWriter;
use Hryvinskyi\Llm\Test\Unit\Model\Wizard\BuildsTheConnection;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestContentInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use PHPUnit\Framework\TestCase;

/**
 * The test endpoint hands the typed endpoint and key to the connection tester and answers the result worded from
 * its reason codes, never the key; the save endpoint saves the connection in one write and answers the slice read
 * after it. A request refused whole answers 400 with the reason and writes nothing; any other failure answers 500
 * and is logged
 */
class ConnectionEndpointsTest extends TestCase
{
    use BuildsTheConnection;

    private const TYPED_KEY = 'tk-typed-0123456789abcdef';

    /**
     * What each endpoint answered: the status code set, if any, and the data
     *
     * @var list<array{code: int|null, data: mixed}>
     */
    private array $answers = [];

    /**
     * What the connection tester was asked
     *
     * @var list<array{string, string, string}>
     */
    private array $tested = [];

    /**
     * What the endpoints logged
     *
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->storeTheConnection();
        $this->logger = new Logger();
    }

    public function testBothEndpointsAreTheWizardConnectionsToOpen(): void
    {
        self::assertSame('Hryvinskyi_Llm::setup', Test::ADMIN_RESOURCE);
        self::assertSame('Hryvinskyi_Llm::setup', SaveConnection::ADMIN_RESOURCE);
    }

    public function testATestRunsWithTheTypedKeyAndAnswersReasonsModelsAndWordsWithoutIt(): void
    {
        $result = new ConnectionTestResult(
            ConnectionTestReason::Ok,
            ['hosted-small', 'hosted-large'],
            true,
            'https://hosted.test.example'
        );

        $this->test(
            (string) json_encode(['provider' => 'test_hosted', 'credential' => self::TYPED_KEY]),
            $result
        )->execute();

        self::assertSame([['test_hosted', '', self::TYPED_KEY]], $this->tested);
        self::assertSame(
            [[
                'code' => null,
                'data' => [
                    'successful' => true,
                    'reason' => 'ok',
                    'refusal' => null,
                    'origin' => 'https://hosted.test.example',
                    'listed' => true,
                    'models' => ['hosted-small', 'hosted-large'],
                    'word' => 'Connected',
                    'note' => '2 models available to this key.',
                    'line' => 'https://hosted.test.example · 2 models',
                ],
            ]],
            $this->answers
        );
        self::assertStringNotContainsString('0123456789abcdef', (string) json_encode($this->answers));
    }

    public function testATestRequestOfTheWrongShapeAnswers400AndTestsNothing(): void
    {
        $result = new ConnectionTestResult(ConnectionTestReason::Ok);

        $this->test('{"provider": "Test Hosted"}', $result)->execute();
        $this->test('not json', $result)->execute();

        self::assertSame([], $this->tested);
        self::assertSame(
            [
                ['code' => 400, 'data' => ['error' => ConnectionRequestReader::REASON_PROVIDER]],
                ['code' => 400, 'data' => ['error' => InvalidWizardRequestException::REASON_BODY]],
            ],
            $this->answers
        );
        self::assertSame([], $this->logger->lines);
    }

    public function testATestThatFailsAnswers500AndIsLogged(): void
    {
        $this->test('{"provider": "test_hosted"}', new \RuntimeException('the tester broke'))->execute();

        self::assertSame([['code' => 500, 'data' => ['error' => 'error']]], $this->answers);
        self::assertCount(1, $this->logger->lines);
    }

    public function testASaveWritesTheConnectionOnceAndAnswersTheSliceThatSaysOnlyWhetherAKeyIsSet(): void
    {
        $writer = new SectionWriter();

        $this->save(
            (string) json_encode([
                'provider' => 'test_compatible',
                'endpoint' => 'https://models.test.example/v1',
                'credential' => self::TYPED_KEY,
            ]),
            $writer
        )->execute();

        self::assertCount(1, $writer->writes);
        self::assertSame([['code' => null, 'data' => $this->connectionSlice()->build()]], $this->answers);
        self::assertStringNotContainsString('0123456789abcdef', (string) json_encode($this->answers));
    }

    public function testARefusedSaveAnswers400AndWritesNothing(): void
    {
        $writer = new SectionWriter();

        $this->save('{"provider": "test_decider"}', $writer)->execute();
        $this->save('{"provider": "test_hosted", "credential": 42}', $writer)->execute();

        self::assertSame([], $writer->writes);
        self::assertSame(
            [
                ['code' => 400, 'data' => ['error' => ConnectionSaverInterface::REASON_NOT_WRITING]],
                ['code' => 400, 'data' => ['error' => 'credential']],
            ],
            $this->answers
        );
    }

    /**
     * The test endpoint over a request with the body given and a tester that answers or throws as given
     *
     * @param string $body
     * @param ConnectionTestResultInterface|\Throwable $outcome
     * @return Test
     */
    private function test(string $body, ConnectionTestResultInterface|\Throwable $outcome): Test
    {
        $tester = $this->createMock(ConnectionTesterInterface::class);
        $tester->method('test')->willReturnCallback(
            function (string $provider, string $endpoint, string $credential) use ($outcome) {
                $this->tested[] = [$provider, $endpoint, $credential];
                if ($outcome instanceof \Throwable) {
                    throw $outcome;
                }

                return $outcome;
            }
        );

        return new Test(
            $this->context($body),
            new JsonBody(new JsonSerializer()),
            new ConnectionRequestReader(),
            $tester,
            new TestAnswer(new TestWording(self::connectionProviders(), new RefusalWording(), 10)),
            $this->jsonAnswer()
        );
    }

    /**
     * The save endpoint over a request with the body given, saving through the writer
     *
     * @param string $body
     * @param SectionWriter $writer
     * @return SaveConnection
     */
    private function save(string $body, SectionWriter $writer): SaveConnection
    {
        return new SaveConnection(
            $this->context($body),
            new JsonBody(new JsonSerializer()),
            new ConnectionRequestReader(),
            $this->connectionSaver($writer),
            $this->connectionSlice(),
            $this->jsonAnswer()
        );
    }

    /**
     * An admin action context carrying a request with the body
     *
     * @param string $body
     * @return Context
     */
    private function context(string $body): Context
    {
        $request = $this->createMock(RequestContentInterface::class);
        $request->method('getContent')->willReturn($body);
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);

        return $context;
    }

    /**
     * The real JSON answer over a result factory whose results record what they are given
     *
     * @return JsonAnswer
     */
    private function jsonAnswer(): JsonAnswer
    {
        $factory = $this->createMock(JsonFactory::class);
        $factory->method('create')->willReturnCallback(function (): Json {
            $code = null;
            $json = $this->createMock(Json::class);
            $json->method('setHttpResponseCode')->willReturnCallback(
                static function (int $status) use (&$code, $json): Json {
                    $code = $status;

                    return $json;
                }
            );
            $json->method('setData')->willReturnCallback(function (mixed $data) use (&$code, $json): Json {
                $this->answers[] = ['code' => $code, 'data' => $data];

                return $json;
            });

            return $json;
        });

        return new JsonAnswer($factory, $this->logger);
    }
}
