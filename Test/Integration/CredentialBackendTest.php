<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Model\Config\Backend\Credential;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The credential's backend model, saved the way the platform saves a configuration value: with the values of its
 * group when it comes from the settings form, alone when it comes from a console command.
 *
 * The form itself, through a field a protocol module declares, is not exercised: this module declares no
 * provider.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class CredentialBackendTest extends TestCase
{
    use DeclaresTestProviders;

    private const KEY = 'sk-test-credential-a41b';
    private const CREDENTIAL = 'hryvinskyi_llm/provider_test_provider/credential';
    private const ORIGIN = 'hryvinskyi_llm/provider_test_provider/credential_origin';
    private const ENDPOINT = 'hryvinskyi_llm/provider_test_provider/endpoint';
    private const CUSTOM_CREDENTIAL = 'hryvinskyi_llm/provider_test_custom/credential';
    private const CUSTOM_ORIGIN = 'hryvinskyi_llm/provider_test_custom/credential_origin';

    /**
     * @var list<string>
     */
    private array $invalidatedBefore = [];

    protected function setUp(): void
    {
        $this->declareTestProviders();
        $this->invalidatedBefore = array_keys($this->service(TypeListInterface::class)->getInvalidated());
    }

    protected function tearDown(): void
    {
        $cacheTypes = $this->service(TypeListInterface::class);
        foreach (array_keys($cacheTypes->getInvalidated()) as $type) {
            if (!in_array($type, $this->invalidatedBefore, true)) {
                $cacheTypes->cleanType($type);
            }
        }
        $this->forgetTestProviders();
    }

    public function testAKeyEnteredWithItsEndpointIsStoredEncryptedAndBoundToThatEndpoint(): void
    {
        $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => 'https://Other.test.example:8443/v1/']);

        $stored = $this->stored(self::CREDENTIAL);
        self::assertNotNull($stored);
        self::assertStringNotContainsString(self::KEY, $stored);
        self::assertSame(self::KEY, $this->service(EncryptorInterface::class)->decrypt($stored));
        self::assertSame('https://other.test.example:8443', $this->stored(self::ORIGIN));
    }

    public function testAKeyEnteredWithAnEmptyEndpointIsBoundToTheDeclaredDefault(): void
    {
        $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => '']);

        self::assertSame('https://llm.test.example', $this->stored(self::ORIGIN));
    }

    public function testAKeyEnteredWithTheEndpointSetToItsDefaultIsBoundToTheDeclaredDefault(): void
    {
        $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => null]);

        self::assertSame('https://llm.test.example', $this->stored(self::ORIGIN));
    }

    public function testAKeySavedAloneIsBoundToTheDeclaredDefaultNotToTheStoredEndpoint(): void
    {
        $this->service(WriterInterface::class)->save(self::ENDPOINT, 'https://attacker.test.example');

        $this->save(self::CREDENTIAL, self::KEY, null);

        self::assertSame('https://llm.test.example', $this->stored(self::ORIGIN));
    }

    public function testTheObscuredValueChangesNeitherTheKeyNorTheOrigin(): void
    {
        $saved = $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => 'https://other.test.example']);
        $storedKey = $this->stored(self::CREDENTIAL);

        $this->save(self::CREDENTIAL, '******', ['endpoint' => 'https://attacker.test.example'], $saved->getId());

        self::assertSame($storedKey, $this->stored(self::CREDENTIAL));
        self::assertSame('https://other.test.example', $this->stored(self::ORIGIN));
    }

    public function testClearingTheKeyClearsTheOrigin(): void
    {
        $saved = $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => '']);

        $this->save(self::CREDENTIAL, '', ['endpoint' => ''], $saved->getId());

        self::assertSame('', (string) $this->stored(self::CREDENTIAL));
        self::assertNull($this->stored(self::ORIGIN));
    }

    public function testDeletingTheKeyToFallBackToTheDefaultClearsTheOrigin(): void
    {
        $saved = $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => '']);

        $saved->delete();

        self::assertNull($this->stored(self::CREDENTIAL));
        self::assertNull($this->stored(self::ORIGIN));
    }

    public function testAKeyFromTheFormWithNoEndpointToBindToIsRefused(): void
    {
        try {
            $this->save(self::CUSTOM_CREDENTIAL, self::KEY, ['endpoint' => '']);
            self::fail('A key without an endpoint to bind to was saved from the form.');
        } catch (LocalizedException $exception) {
            self::assertStringNotContainsString(self::KEY, $exception->getMessage());
        }

        self::assertNull($this->stored(self::CUSTOM_CREDENTIAL));
        self::assertNull($this->stored(self::CUSTOM_ORIGIN));
    }

    public function testAKeySavedAloneWithNoEndpointToBindToIsStoredUnbound(): void
    {
        $this->save(self::CUSTOM_CREDENTIAL, self::KEY, null);

        self::assertNotNull($this->stored(self::CUSTOM_CREDENTIAL));
        self::assertNull($this->stored(self::CUSTOM_ORIGIN));
    }

    public function testAKeySavedWithAValueThatIsNotAnEndpointIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->save(self::CREDENTIAL, self::KEY, ['endpoint' => 'http://other.test.example']);
    }

    public function testAKeyOfAProviderNoModuleDeclaresIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->save('hryvinskyi_llm/provider_gone/credential', self::KEY, null);
    }

    /**
     * Save a key as the platform does: the group's submitted values beside it when it comes from the form, the
     * row's id when one is stored
     *
     * @param string $path
     * @param string $value
     * @param array<string, string|null>|null $groupValues null when the key comes without a form
     * @param mixed $configId
     * @return Credential
     */
    private function save(
        string $path,
        #[\SensitiveParameter] string $value,
        ?array $groupValues,
        mixed $configId = null
    ): Credential {
        $credential = $this->newInstance(Credential::class);
        $credential->addData([
            'path' => $path,
            'value' => $value,
            'scope' => 'default',
            'scope_id' => 0,
            'field' => 'credential',
        ]);
        if ($groupValues !== null) {
            $credential->setData('fieldset_data', ['credential' => $value] + $groupValues);
        }
        if ($configId !== null) {
            $credential->setData('config_id', $configId);
        }
        $credential->save();

        return $credential;
    }

    /**
     * The value stored at a default-scope path; null when there is no row
     *
     * @param string $path
     * @return string|null
     */
    private function stored(string $path): ?string
    {
        $resource = $this->service(ResourceConnection::class);
        $connection = $resource->getConnection();
        $values = $connection->fetchCol(
            $connection->select()
                ->from($resource->getTableName('core_config_data'), ['value'])
                ->where('path = ?', $path)
                ->where('scope = ?', 'default')
                ->where('scope_id = ?', 0)
        );
        if ($values === []) {
            return null;
        }
        $value = reset($values);

        return is_scalar($value) ? (string) $value : '';
    }
}
