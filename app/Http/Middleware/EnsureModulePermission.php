<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModulePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $routeName = (string) $request->route()?->getName();
        $module = self::moduleForRoute($routeName);

        if (! $user || ! $module || $user->isSuperAdmin()) {
            return $next($request);
        }

        $action = match (true) {
            str_contains($routeName, '.import') => 'upload_excel',
            str_ends_with($routeName, '.create') => 'add',
            str_ends_with($routeName, '.edit') => 'edit',
            in_array($request->method(), ['GET', 'HEAD'], true) => 'view',
            $request->isMethod('POST') => 'add',
            $request->isMethod('DELETE') => 'delete',
            $request->isMethod('PUT', 'PATCH') => 'edit',
            default => 'view',
        };

        if (! $user->hasModulePermission($module, $action)) {
            $moduleLabel = str($module)->replace('_', ' ')->title();
            $actionLabel = str($action)->replace('_', ' ')->title();

            return redirect()->back()->with('permission_denied', [
                'title' => 'Not approved',
                'message' => "You don't have permission to {$actionLabel} in {$moduleLabel}. Please contact your Super Admin.",
            ]);
        }

        return $next($request);
    }

    public static function moduleForRoute(string $name): ?string
    {
        $prefixes = [
            'irrigation-assets.overview' => 'irrigation_infrastructure',
            'dashboard' => 'dashboard',
            'staff-profiles.' => 'staff_profile', 'staff.' => 'staff_profile',
            'user-management.' => 'user_management',
            'productive-partnership.' => 'productive_partnership', 'farmer-organizations.' => 'farmer_organizations',
            'selected-eois.' => 'received_all_eoi',
            'reviewed-interviews.' => 'review_interviews',
            'field-visits.' => 'field_visits', 'approved-farmer-producer-groups.' => 'proposal_preparation', 'full-proposals.' => 'proposal_preparation',
            'agreement-sign-fop.' => 'agreement_signed_fop',
            'youth-women.' => 'youth_women', 'individual-eois.' => 'individual_eois',
            'individual-workflow.reviewed-interviews' => 'individual_review_interviews',
            'individual-workflow.field-visits' => 'individual_field_visits',
            'individual-workflow.approved' => 'individual_proposals',
            'individual-workflow.full-proposals' => 'individual_full_proposals',
            'individual-workflow.agreements' => 'individual_agreements',
            'individual-workflow.' => 'individual_proposals', 'individual-agreement.' => 'individual_agreements',
            'business-information.' => 'business_information',
            'component-two.' => 'component_two', 'cascade-registration.' => 'cascade_registration', 'tank-registration.' => 'tank_registration',
            'irrigation-assets.' => 'irrigation_assets', 'irrigation-farmer-organizations.' => 'irrigation_farmer_organizations',
            'cerc.' => 'cerc', 'cerc-farmer-organizations.' => 'cerc_farmer_organizations', 'cerc-assets.' => 'cerc_minor_scheme_details',
            'reports.' => 'reports', 'settings.' => 'settings',
            'projects.' => 'projects', 'beneficiaries.' => 'beneficiaries', 'activities.' => 'activities',
            'irrigation-assets' => 'irrigation_infrastructure',
        ];

        foreach ($prefixes as $prefix => $module) {
            if ($name === $prefix || str_starts_with($name, $prefix)) {
                return $module;
            }
        }

        return null;
    }
}
