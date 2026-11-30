<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

/**
 * What an IP address is, as far as the transport's rules care:
 * - `public`: allowed;
 * - `loopback`: this machine, allowed (a model served on this machine is a real use);
 * - `private`: a private network, refused unless the deployment configuration allows private addresses;
 * - `forbidden`: link-local (which holds the cloud metadata services), unspecified, multicast or reserved, always
 *   refused.
 */
enum AddressClass: string
{
    case Public = 'public';
    case Loopback = 'loopback';
    case Private = 'private';
    case Forbidden = 'forbidden';
}
