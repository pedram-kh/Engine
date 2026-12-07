<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Enums;

use App\Core\Tenancy\CurrentAgencyRole;
use App\Core\Tenancy\EditorWall;

/**
 * Roles a user can hold within an agency. Persisted on
 * agency_users.role (docs/03-DATA-MODEL.md §3). The full Phase 1 set:
 *
 *   - agency_admin   — full agency control, billing, user management
 *   - agency_manager — campaigns + creators; no billing or user management
 *   - agency_staff   — execute campaigns; cannot create brands or users
 *   - agency_editor  — PL-7.1: a video editor. Walled off: refused (404) on every agency route except the ones named in
 *                      {@see EditorWall}, and never counted as a member by a policy
 *                      ({@see CurrentAgencyRole}). Invited by an admin only, behind `editing_enabled`.
 *
 * See docs/20-PHASE-1-SPEC.md §4.2 for behavioral expectations.
 */
enum AgencyRole: string
{
    case AgencyAdmin = 'agency_admin';
    case AgencyManager = 'agency_manager';
    case AgencyStaff = 'agency_staff';
    case AgencyEditor = 'agency_editor';

    /** The three roles of the agency workspace (everyone but an editor). */
    public function isWorkspaceRole(): bool
    {
        return $this !== self::AgencyEditor;
    }
}
