<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Backend;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;

/**
 * The backend model of a provider's endpoint, `hryvinskyi_llm/provider_<code>/endpoint`.
 *
 * A module that ships a provider declares this class on its endpoint field. An empty value means "the provider's
 * default endpoint". Any other value must be an endpoint — `https://host[:port][/path]`, or `http://` to this
 * machine only, without user information, query or fragment — and is stored without a trailing `/`.
 *
 * Changing the endpoint does not move a stored key: a key goes only to the origin it was saved for, so it stops
 * being used until it is entered again with the new endpoint.
 *
 * @api
 */
class Endpoint extends Value
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param EndpointRules $endpointRules
     * @param AbstractResource|null $resource
     * @param AbstractDb<\Magento\Framework\DataObject>|null $resourceCollection
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly EndpointRules $endpointRules,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Refuse a value that is not an endpoint; keep a valid one without its trailing `/`
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = $this->getData('value');
        $endpoint = is_scalar($value) ? trim((string) $value) : '';
        if ($endpoint !== '') {
            try {
                $endpoint = $this->endpointRules->normalize($endpoint);
            } catch (InvalidRequestException $exception) {
                throw new LocalizedException($this->refusal(), $exception);
            }
        }
        $this->setData('value', $endpoint);

        return parent::beforeSave();
    }

    /**
     * What the merchant reads when the value is refused
     *
     * @return Phrase
     */
    private function refusal(): Phrase
    {
        return __('Enter https://host[:port][/path], or http:// to this machine only; no user, query or fragment.');
    }
}
