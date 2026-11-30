<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Magento\Framework\Notification\NotifierInterface;

/**
 * Keeps every admin notice it is given, as severity, title and description
 */
class Notifier implements NotifierInterface
{
    /**
     * @var list<array{severity: int, title: string, description: string}>
     */
    public array $notices = [];

    /**
     * @param int $severity
     * @param string $title
     * @param string|string[] $description
     * @param string $url
     * @param bool $isInternal
     * @return $this
     */
    public function add($severity, $title, $description, $url = '', $isInternal = true)
    {
        $this->notices[] = [
            'severity' => (int) $severity,
            'title' => (string) $title,
            'description' => is_array($description) ? implode("\n", $description) : (string) $description,
        ];

        return $this;
    }

    /**
     * @param string $title
     * @param string|string[] $description
     * @param string $url
     * @param bool $isInternal
     * @return $this
     */
    public function addCritical($title, $description, $url = '', $isInternal = true)
    {
        return $this->add(1, $title, $description, $url, $isInternal);
    }

    /**
     * @param string $title
     * @param string|string[] $description
     * @param string $url
     * @param bool $isInternal
     * @return $this
     */
    public function addMajor($title, $description, $url = '', $isInternal = true)
    {
        return $this->add(2, $title, $description, $url, $isInternal);
    }

    /**
     * @param string $title
     * @param string|string[] $description
     * @param string $url
     * @param bool $isInternal
     * @return $this
     */
    public function addMinor($title, $description, $url = '', $isInternal = true)
    {
        return $this->add(3, $title, $description, $url, $isInternal);
    }

    /**
     * @param string $title
     * @param string|string[] $description
     * @param string $url
     * @param bool $isInternal
     * @return $this
     */
    public function addNotice($title, $description, $url = '', $isInternal = true)
    {
        return $this->add(4, $title, $description, $url, $isInternal);
    }
}
