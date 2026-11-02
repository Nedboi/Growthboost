<?php

namespace App\Services\AI\Tools;

/**
 * Tool risk classification (Phase 11 — human approval policy).
 *
 * READ                    -> automatic execution
 * LOW_RISK_WRITE          -> automatic (drafts, records inside GrowthBoost)
 * HIGH_RISK_WRITE         -> follows tenant worker mode (approval unless AUTO)
 * EXTERNAL_COMMUNICATION  -> governed by AiGovernanceService + worker mode
 * PUBLISH                 -> requires approval unless tenant explicitly enabled
 */
class ToolRisk
{
    public const READ = 'read';
    public const LOW_RISK_WRITE = 'low_risk_write';
    public const HIGH_RISK_WRITE = 'high_risk_write';
    public const EXTERNAL_COMMUNICATION = 'external_communication';
    public const PUBLISH = 'publish';
}
