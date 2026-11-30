<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Backend;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Connection\CredentialBinding;
use Hryvinskyi\Llm\Model\Health\ProviderHealthInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * The backend model of a provider's credential, `hryvinskyi_llm/provider_<code>/credential`.
 *
 * A module that ships a provider declares this class on its credential field (`system.xml`) and on the
 * credential's path (`config.xml`, attribute `backend_model`), so that the platform decrypts a stored value and
 * leaves one that comes from an environment variable as it is. A module that declares a provider also lists its
 * credential path as sensitive (the `sensitive` argument of `Magento\Config\Model\Config\TypePool` in its
 * `di.xml`), so that a configuration dump never writes the key into the shared `app/etc/config.php`: the paths are
 * per provider, so this module cannot list them itself.
 *
 * It keeps everything the platform's encrypted field does: the key is stored encrypted, an obscured value
 * (`******`, what the form sends back) means "unchanged" and saves nothing, an empty value clears the key.
 * On top of that it binds a key to the endpoint it was saved for: when a key is actually entered it stores, in
 * the same transaction, the origin of that endpoint at `…/credential_origin`:
 * - the endpoint field was saved with the key (even empty, or set to its default): the origin of that endpoint, or
 *   of the provider's declared default when it is empty;
 * - no endpoint field came with the key: the origin of the provider's declared default — never of an endpoint a
 *   setting already holds;
 * - there is no endpoint to bind to: when the endpoint field came with the key the save is refused, asking for
 *   the endpoint; otherwise the key is stored without an origin, and goes only to the declared default.
 * Clearing the key, or deleting it to fall back to the default, clears the origin; an obscured value changes
 * neither. A path whose provider is not declared is refused.
 *
 * A key that is actually saved, cleared or deleted also ends the provider's pause (ProviderHealthInterface) in the
 * same transaction: a provider that refused its old key is called again with the new one. An obscured value ends
 * nothing, since the key it stands for is the one that was refused.
 *
 * @api
 */
class Credential extends Encrypted
{
    /**
     * The origin to store once the key is saved: null leaves it as it is, empty removes it
     *
     * @var string|null
     */
    private ?string $originToStore = null;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param EncryptorInterface $encryptor
     * @param ProviderRegistryInterface $providers
     * @param CredentialBinding $binding
     * @param ProviderPaths $paths
     * @param WriterInterface $configWriter
     * @param ProviderHealthInterface $health
     * @param AbstractResource|null $resource
     * @param AbstractDb<\Magento\Framework\DataObject>|null $resourceCollection
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        EncryptorInterface $encryptor,
        private readonly ProviderRegistryInterface $providers,
        private readonly CredentialBinding $binding,
        private readonly ProviderPaths $paths,
        private readonly WriterInterface $configWriter,
        private readonly ProviderHealthInterface $health,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $registry,
            $config,
            $cacheTypeList,
            $encryptor,
            $resource,
            $resourceCollection,
            $data
        );
    }

    /**
     * Decide the origin the key is bound to, then encrypt the key as the platform's encrypted field does
     *
     * @return void
     * @throws LocalizedException when the provider is not declared, or the key has no endpoint to be bound to
     */
    public function beforeSave()
    {
        $this->originToStore = $this->originFor($this->provider(), $this->valueAsString());
        parent::beforeSave();
    }

    /**
     * Store or clear the bound origin, and end the provider's pause, in the transaction that saved the key
     *
     * Called only when the key was saved: an obscured value saves nothing and reaches no after-save.
     *
     * @return $this
     * @throws LocalizedException when the provider's pause cannot be ended
     */
    public function afterSave()
    {
        $origin = $this->originToStore;
        $this->originToStore = null;
        if ($origin !== null) {
            $this->writeOrigin($origin);
            $this->endPause();
        }

        return parent::afterSave();
    }

    /**
     * Clear the bound origin, and end the provider's pause, in the transaction that deleted the key
     *
     * @return $this
     * @throws LocalizedException when the provider's pause cannot be ended
     */
    public function afterDelete()
    {
        $this->writeOrigin('');
        $this->endPause();

        return parent::afterDelete();
    }

    /**
     * End the pause of the provider the saved path belongs to
     *
     * @return void
     * @throws LocalizedException
     */
    private function endPause(): void
    {
        $code = $this->paths->providerCodeOf($this->pathAsString());
        if ($code !== null) {
            $this->health->clear($code);
        }
    }

    /**
     * The origin to store for the value being saved: null when the value is obscured, empty to clear it
     *
     * The obscured and empty tests are the platform's encrypted field's own, so the origin changes exactly when
     * the key does.
     *
     * @param ProviderInterface $provider
     * @param string $value
     * @return string|null
     * @throws LocalizedException
     */
    private function originFor(ProviderInterface $provider, #[\SensitiveParameter] string $value): ?string
    {
        if ($value === '' || $value === '0') {
            return '';
        }
        if (preg_match('/^\*+$/', $value) === 1) {
            return null;
        }
        $submittedEndpoint = $this->submittedEndpoint();
        try {
            $origin = $this->binding->originFor($provider, $submittedEndpoint);
        } catch (InvalidRequestException $exception) {
            throw new LocalizedException(
                __('The endpoint saved with the key is not a valid endpoint, so the key was not saved.'),
                $exception
            );
        }
        if ($origin === null && $submittedEndpoint !== null) {
            throw new LocalizedException(
                __('Enter the endpoint this key is for: %1 has no default endpoint.', __($provider->getLabel()))
            );
        }

        return $origin ?? '';
    }

    /**
     * The endpoint saved together with the key; null when no endpoint field came with it
     *
     * @return string|null
     */
    private function submittedEndpoint(): ?string
    {
        $submitted = $this->getData('fieldset_data');
        if (!is_array($submitted) || !array_key_exists(ProviderPaths::ENDPOINT, $submitted)) {
            return null;
        }
        $endpoint = $submitted[ProviderPaths::ENDPOINT];

        return is_scalar($endpoint) ? (string) $endpoint : '';
    }

    /**
     * The provider the saved path belongs to
     *
     * @return ProviderInterface
     * @throws LocalizedException when the path names no declared provider
     */
    private function provider(): ProviderInterface
    {
        $code = $this->paths->providerCodeOf($this->pathAsString());
        if ($code === null || !$this->providers->has($code)) {
            throw new LocalizedException(
                __('This key belongs to no AI provider that is installed, so it was not saved.')
            );
        }

        return $this->providers->get($code);
    }

    /**
     * Store the bound origin beside the key, at the key's scope; an empty origin removes it
     *
     * @param string $origin
     * @return void
     */
    private function writeOrigin(string $origin): void
    {
        $code = $this->paths->providerCodeOf($this->pathAsString());
        if ($code === null) {
            return;
        }
        $path = $this->paths->path($code, ProviderPaths::CREDENTIAL_ORIGIN);
        $scope = $this->getData('scope');
        $scope = is_string($scope) && $scope !== '' ? $scope : ScopeConfigInterface::SCOPE_TYPE_DEFAULT;
        $scopeId = $this->getData('scope_id');
        $scopeId = is_numeric($scopeId) ? (int) $scopeId : 0;
        if ($origin === '') {
            $this->configWriter->delete($path, $scope, $scopeId);

            return;
        }
        $this->configWriter->save($path, $origin, $scope, $scopeId);
    }

    /**
     * The value being saved, as a string
     *
     * @return string
     */
    private function valueAsString(): string
    {
        $value = $this->getData('value');

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The path being saved, as a string
     *
     * @return string
     */
    private function pathAsString(): string
    {
        $path = $this->getData('path');

        return is_string($path) ? $path : '';
    }
}
