/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What holds a step's Continue back, as the connection item worded it, under the step's card. Announced politely as
 * it changes, so the person hears why Continue waits.
 */
import type { JSX } from 'preact';
import type { ItemIssue, StepId } from '@hryvinskyi/admin-setup-wizard';

export interface StepIssuesProps {
    readonly issues: readonly ItemIssue[];
    readonly step: StepId;
}

export function StepIssues({ issues, step }: StepIssuesProps): JSX.Element {
    return (
        <div role="status">
            {issues.filter((issue) => issue.step === step).map((issue) => <p key={issue.message}>{issue.message}</p>)}
        </div>
    );
}
