<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;

/**
 * What a call costs and what it reserves, in billionths of a US dollar, from the price it has when it is made.
 *
 * The price is the one ModelPricesInterface gives: the provider's catalogue, else the merchant's manual price. A
 * manual price counts exactly as a catalogue one; only where it came from is kept apart. A call without a price
 * has an unknown cost: it adds nothing to the month's spend, and the money budget neither counts nor stops it.
 *
 * The cost of a priced call:
 * - with the usage the provider reported: input tokens × the input price + output tokens × the output price;
 * - a call that timed out with no usage reported: the request was sent and may have been processed and billed, so
 *   the estimate of its input × the input price, marked as estimated;
 * - any other call with no usage reported (an address refused, a connection that failed, a key refused, a request
 *   to slow down, a server error): 0, since nothing was billed.
 * Every amount is integer arithmetic; a product too large for an integer is held at the largest one, so money is
 * never a float and never wraps round.
 */
class CallCost
{
    /**
     * Outcomes whose request may have been billed although the provider reported no usage
     */
    private const BILLED_WITHOUT_USAGE = [
        Outcome::TimedOut->value => true,
    ];

    /**
     * @param CostFactoryInterface $costs
     */
    public function __construct(
        private readonly CostFactoryInterface $costs
    ) {
    }

    /**
     * The cost of a call that ended
     *
     * @param PriceQuoteInterface|null $quote the call's price; null when it has none
     * @param Outcome $outcome how the call ended
     * @param UsageInterface $usage what the provider reported
     * @param int $estimatedInputTokens TokenEstimate's count of what was sent
     * @return CostInterface
     */
    public function of(
        ?PriceQuoteInterface $quote,
        Outcome $outcome,
        UsageInterface $usage,
        int $estimatedInputTokens
    ): CostInterface {
        if ($quote === null) {
            return $this->costs->unpriced();
        }
        $price = $quote->getPrice();
        if ($usage->getInputTokens() > 0 || $usage->getOutputTokens() > 0) {
            return $this->costs->priced(
                $this->plus(
                    $this->times($usage->getInputTokens(), $price->getInputNanoPerToken()),
                    $this->times($usage->getOutputTokens(), $price->getOutputNanoPerToken())
                ),
                $quote->getSource()
            );
        }
        if (isset(self::BILLED_WITHOUT_USAGE[$outcome->value])) {
            return $this->costs->priced(
                $this->times($estimatedInputTokens, $price->getInputNanoPerToken()),
                $quote->getSource(),
                true
            );
        }

        return $this->costs->priced(0, $quote->getSource());
    }

    /**
     * What a priced call reserves before it is sent: its estimated input and its whole output cap at the price
     *
     * The output cap is the request's after the store's longest-answer ceiling. A model that spends output tokens
     * on reasoning beyond the cap can cost more than it reserved; the month can pass its budget by that difference
     * and no more.
     *
     * @param PriceQuoteInterface $quote
     * @param int $estimatedInputTokens
     * @param int $outputCap
     * @return int billionths of a US dollar, 0 or more
     */
    public function reservation(PriceQuoteInterface $quote, int $estimatedInputTokens, int $outputCap): int
    {
        $price = $quote->getPrice();

        return $this->plus(
            $this->times($estimatedInputTokens, $price->getInputNanoPerToken()),
            $this->times($outputCap, $price->getOutputNanoPerToken())
        );
    }

    /**
     * Tokens × a price per token, 0 for anything below 1, held at the largest integer
     *
     * @param int $tokens
     * @param int $nanoPerToken
     * @return int
     */
    private function times(int $tokens, int $nanoPerToken): int
    {
        if ($tokens <= 0 || $nanoPerToken <= 0) {
            return 0;
        }

        return $tokens > intdiv(PHP_INT_MAX, $nanoPerToken) ? PHP_INT_MAX : $tokens * $nanoPerToken;
    }

    /**
     * The sum of two amounts of 0 or more, held at the largest integer
     *
     * @param int $first
     * @param int $second
     * @return int
     */
    private function plus(int $first, int $second): int
    {
        return $first > PHP_INT_MAX - $second ? PHP_INT_MAX : $first + $second;
    }
}
