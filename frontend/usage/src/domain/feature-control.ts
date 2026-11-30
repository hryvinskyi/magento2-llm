/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the "By feature" table shows in a feature's State cell, for each of the seven states a feature can be in:
 *
 * - `switch`: a switch the user flips — only for a user who may switch features, and only while switching is what
 *   decides whether the feature sends (it is available, or the merchant switched it off);
 * - `pill`: a quiet state for something no switch on this page changes (the module is off, nothing serves the
 *   feature), and the switchable states for a user who may not switch;
 * - `reason`: a feature paused by something that passes (a refused key, the budget, the daily limit), with the moment
 *   it ends when there is one: its switch gives way to the reason.
 */
import type { FeatureState, FeatureStateCode } from './summary.ts';

/** What each kind of control carries. */
export interface FeatureControls {
    readonly switch: { readonly on: boolean };
    readonly pill: { readonly state: FeatureStateCode; readonly tone: 'ok' | 'muted' };
    readonly reason: { readonly state: FeatureStateCode; readonly until: number | null };
}

export type FeatureControl<K extends keyof FeatureControls = keyof FeatureControls> = {
    [P in K]: { readonly kind: P } & FeatureControls[P];
}[K];

type ControlOf = (state: FeatureState, canSwitch: boolean) => FeatureControl;

const switchable = (on: boolean): ControlOf => (state, canSwitch) =>
    (canSwitch ? { kind: 'switch', on } : { kind: 'pill', state: state.state, tone: on ? 'ok' : 'muted' });

const quiet: ControlOf = (state) => ({ kind: 'pill', state: state.state, tone: 'muted' });

const reason: ControlOf = (state) => ({ kind: 'reason', state: state.state, until: state.until });

const CONTROLS = {
    available: switchable(true),
    feature_off: switchable(false),
    module_off: quiet,
    not_configured: quiet,
    key_refused: reason,
    budget_paused: reason,
    daily_limit_reached: reason,
} as const satisfies Record<FeatureStateCode, ControlOf>;

export const featureControlOf = (state: FeatureState, canSwitch: boolean): FeatureControl =>
    CONTROLS[state.state](state, canSwitch);
