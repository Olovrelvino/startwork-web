<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\JobPostLifecycle;
use App\SubscriptionPurchases;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(Request $request, SubscriptionPurchases $purchases): View
    {
        $purchases->activateDue();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'filter' => ['nullable', 'in:all,new,no_trial,trial_active,trial_expired'],
        ]);
        $now = now();
        $subscriptionSummary = DB::table('company_subscriptions')->select('company_id')
            ->selectRaw('COUNT(*) as subscription_count')
            ->selectRaw("MAX(CASE WHEN source = 'admin_trial' THEN expires_at END) as trial_expires_at")
            ->selectRaw("MAX(CASE WHEN source = 'admin_trial' THEN status END) as trial_status")
            ->groupBy('company_id');
        $jobSummary = DB::table('job_posts')->select('company_id')->selectRaw('COUNT(*) as job_count')->groupBy('company_id');
        $companies = DB::table('companies')
            ->leftJoin('users as owners', 'companies.owner_user_id', '=', 'owners.id')
            ->leftJoinSub($subscriptionSummary, 'subscriptions', fn ($join) => $join->on('subscriptions.company_id', '=', 'companies.id'))
            ->leftJoinSub($jobSummary, 'jobs', fn ($join) => $join->on('jobs.company_id', '=', 'companies.id'))
            ->select('companies.id', 'companies.name', 'companies.location', 'companies.owner_user_id', 'companies.created_by', 'companies.logo', 'companies.created_at', 'owners.role as owner_role', 'subscriptions.subscription_count', 'subscriptions.trial_expires_at', 'subscriptions.trial_status', 'jobs.job_count')
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where('companies.name', 'like', '%'.$search.'%'))
            ->when($filters['filter'] ?? null, function ($query, $filter) use ($now): void {
                match ($filter) {
                    'new' => $query->where('companies.created_at', '>', $now->copy()->subDay())
                        ->where('companies.created_at', '<=', $now),
                    'no_trial' => $query->where('owners.role', 'employer')->whereNull('subscriptions.trial_expires_at'),
                    'trial_active' => $query->where('subscriptions.trial_status', 'active')->where('subscriptions.trial_expires_at', '>', $now),
                    'trial_expired' => $query->whereNotNull('subscriptions.trial_expires_at')->where(fn ($trial) => $trial->where('subscriptions.trial_status', '!=', 'active')->orWhere('subscriptions.trial_expires_at', '<=', $now)),
                    default => null,
                };
            })
            ->orderByDesc('companies.created_at')->orderByDesc('companies.id')
            ->paginate(10)->withQueryString();

        return view('admin.companies.index', compact('companies'));
    }

    public function show(Request $request, string $id, SubscriptionPurchases $purchases): View
    {
        $purchases->activateForCompany($id);
        $company = DB::table('companies')->leftJoin('users as owners', 'companies.owner_user_id', '=', 'owners.id')
            ->where('companies.id', $id)->select('companies.*', 'owners.role as owner_role')->first();
        abort_if($company === null, 404);

        $companyJobs = DB::table('job_posts')->where('company_id', $id);
        JobPostLifecycle::expireDue($companyJobs);

        $jobs = $companyJobs
            ->select('id', 'title', 'status', 'posted_by', 'created_at', 'expires_at')
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(15);
        $canManage = $company->owner_user_id === $request->user()->id || $company->owner_role === 'employer';
        $canCreateJob = $company->owner_user_id === $request->user()->id;
        $trial = DB::table('company_subscriptions')->where('company_id', $id)
            ->where('source', 'admin_trial')->orderByDesc('starts_at')->first();
        $hasSubscriptionHistory = DB::table('company_subscriptions')->where('company_id', $id)->exists();
        $canGrantTrial = $company->owner_role === 'employer' && ! $hasSubscriptionHistory;
        $canDelete = $jobs->total() === 0 && ! $hasSubscriptionHistory;
        $packages = $canGrantTrial
            ? DB::table('packages')->where('name', 'Basic')->get()
            : collect();

        return view('admin.companies.show', compact('company', 'jobs', 'canManage', 'canCreateJob', 'canDelete', 'trial', 'canGrantTrial', 'packages'));
    }
}
