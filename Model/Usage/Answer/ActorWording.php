<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Model\Call\CallActorInterface;

/**
 * Words who asked for a request, as the request drawer says it: the role the core read when the call was made
 *
 * An admin is named by the role only: this module reads no admin user's name, only the id the journal keeps.
 */
class ActorWording
{
    /**
     * The phrase of an actor, in the reader's language
     *
     * @param string $actor One of CallActorInterface's constants
     * @return string
     */
    public function phraseFor(string $actor): string
    {
        $phrases = [
            CallActorInterface::ADMIN => __('asked by an admin'),
            CallActorInterface::CRON => __('the background run'),
            CallActorInterface::CLI => __('a console command'),
        ];

        return (string) ($phrases[$actor] ?? __('asked from somewhere not known'));
    }
}
