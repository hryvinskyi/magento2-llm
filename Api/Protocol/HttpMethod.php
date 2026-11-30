<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * The HTTP methods a protocol may send through the transport
 *
 * @api
 */
enum HttpMethod: string
{
    case Get = 'GET';
    case Post = 'POST';

    /**
     * Whether a request with this method carries a body
     *
     * @return bool
     */
    public function carriesBody(): bool
    {
        return $this === self::Post;
    }
}
