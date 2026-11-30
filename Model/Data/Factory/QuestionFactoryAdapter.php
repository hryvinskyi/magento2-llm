<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\QuestionKind;

/**
 * Creates questions through the factory Magento generates for QuestionInterface
 */
class QuestionFactoryAdapter implements QuestionFactoryInterface
{
    /**
     * @param QuestionInterfaceFactory $questionFactory
     */
    public function __construct(
        private readonly QuestionInterfaceFactory $questionFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function yesNo(string $id, string $instructions): QuestionInterface
    {
        return $this->questionFactory->create([
            'id' => $id,
            'kind' => QuestionKind::YesNo,
            'instructions' => $instructions,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function choice(string $id, string $instructions, array $criteria): QuestionInterface
    {
        return $this->questionFactory->create([
            'id' => $id,
            'kind' => QuestionKind::Choice,
            'instructions' => $instructions,
            'criteria' => $criteria,
        ]);
    }
}
