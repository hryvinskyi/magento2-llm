<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Magento\Framework\Phrase;

/**
 * What the admin is told about why a provider is not used, one sentence per refusal.
 *
 * The sentences name no stored value: not the key, not the model text, not the endpoint. A refusal about the
 * model field holding the key in particular must not echo the field, since its text is the key.
 */
class RefusalWording
{
    /**
     * The sentence of a refusal, in the admin's locale
     *
     * @param ConnectionRefusal $refusal
     * @return Phrase
     */
    public function sentenceFor(ConnectionRefusal $refusal): Phrase
    {
        $sentences = [
            ConnectionRefusal::UnknownProvider->value => __(
                'No AI provider is installed under this code; its module was removed or disabled.'
            ),
            ConnectionRefusal::InvalidEndpoint->value => __('The endpoint setting is not a valid endpoint.'),
            ConnectionRefusal::NoEndpoint->value => __('Enter the endpoint: this provider has no default one.'),
            ConnectionRefusal::NoModel->value => __('Enter a model: this provider has no default one.'),
            ConnectionRefusal::InvalidModel->value => __('The model setting is not a model name.'),
            ConnectionRefusal::ModelHoldsCredential->value => __(
                'The model field holds the API key. Put the key in the key field and the model name in the model '
                . 'field; until then this provider is not used.'
            ),
            ConnectionRefusal::NoCredential->value => __('Enter the API key: this provider needs one.'),
            ConnectionRefusal::OriginMismatch->value => __(
                'The API key was saved for another endpoint; save the key again with this endpoint.'
            ),
            ConnectionRefusal::UnboundCredential->value => __(
                'The API key was set without the endpoint it is for; save it again with the endpoint.'
            ),
            ConnectionRefusal::CredentialRefused->value => __(
                'The provider refused the API key. AI features stay unavailable until a working key is saved or a '
                . 'connection test with the saved key passes.'
            ),
        ];

        return $sentences[$refusal->value];
    }
}
