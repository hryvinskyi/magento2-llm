/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The line that says where the connection applies. The AI module's settings exist at the default scope alone, so the
 * wizard shows no scope bar; each connection step says so itself.
 */
import type { JSX } from 'preact';
import { Notice } from '@hryvinskyi/admin-ui';
import { useT } from '@hryvinskyi/admin-setup-wizard';

export function ScopeLine(): JSX.Element {
    const { t } = useT();

    return <Notice tone="info" muted icon="public">{t('llm.wizard.scope')}</Notice>;
}
