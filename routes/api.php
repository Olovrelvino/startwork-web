<?php

use App\GoogleRegistration;
use App\JobCategory;
use App\JobseekerDocument;
use App\Models\User;
use App\Rules\IndonesianPhone;
use App\SubscriptionPurchases;
use App\WebpImage;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| API Routes - StartWork Platform
| Berdasarkan PRD.md, Database.md, dan Architecture.md
|--------------------------------------------------------------------------
*/

// ==========================================
// 1. HEALTH CHECK / DATABASE
// ==========================================
Route::get('/', function () {
    try {
        DB::select('SELECT 1');

        return response()->json([
            'status' => 'success',
            'message' => 'StartWork API is running',
            'database' => 'connected',
        ]);
    } catch (Throwable $e) {
        return response()->json([
            'status' => 'error',
            'database' => 'disconnected',
            'message' => $e->getMessage(),
        ], 503);
    }
});

Route::get('/me', function (Request $request) {
    $user = $request->user();

    return response()->json(['data' => [
        'id' => $user->id,
        'full_name' => $user->full_name,
        'email' => $user->email,
        'role' => $user->role,
        'email_verified_at' => $user->email_verified_at,
    ]]);
})->middleware(['web', 'auth']);

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/job-categories', function (Request $request) {
        abort_unless(in_array($request->user()->role, ['admin', 'employer'], true), 403);
        $query = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $key = JobCategory::key($query['q'] ?? '');

        return response()->json(['data' => collect(JobCategory::PREDEFINED)
            ->filter(fn (string $name): bool => $key === '' || str_contains(JobCategory::key($name), $key))
            ->map(fn (string $name): array => ['name' => $name])->values()]);
    });

    Route::post('/job-categories', function (Request $request) {
        abort_unless(in_array($request->user()->role, ['admin', 'employer'], true), 403);
        $input = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = JobCategory::normalize($input['name']);
        abort_if($name === '' || Str::length($name) > 255, 422, 'Nama kategori tidak valid');
        $name = JobCategory::forAdmin($name, 'name');

        $saved = JobCategory::save($name);

        return response()->json(['data' => ['name' => $saved]]);
    });
});

// ==========================================
// 2. LOWONGAN KERJA (JOB POSTS) - PRD 3.1, 3.2, 4.1
// ==========================================

Route::get('/job-posts', function (Request $request) {
    $jobTypeIsArray = is_array($request->query('job_type'));
    $workTypeIsArray = is_array($request->query('work_type'));
    $categoryIsArray = is_array($request->query('category'));
    $request->validate([
        'category' => $categoryIsArray ? ['sometimes', 'array', 'max:50'] : ['sometimes', 'string', 'max:255'],
        'category.*' => ['string', 'max:255'],
        'location' => ['sometimes', 'string', 'max:255'],
        'job_type' => $jobTypeIsArray ? ['sometimes', 'array', 'max:4'] : ['sometimes', 'string', 'max:255'],
        'job_type.*' => ['string', 'max:255'],
        'work_type' => $workTypeIsArray ? ['sometimes', 'array', 'max:4'] : ['sometimes', 'string', 'max:255'],
        'work_type.*' => ['string', 'max:255'],
        'q' => ['sometimes', 'string', 'max:255'],
        'sort' => ['sometimes', 'in:latest,oldest,a-z,z-a'],
        'created_from' => ['sometimes', 'date_format:Y-m-d'],
        'created_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:created_from'],
        'summary' => ['sometimes', 'in:1'],
    ]);
    $query = DB::table('job_posts')
        ->leftJoin('companies', 'job_posts.company_id', '=', 'companies.id')
        ->where('job_posts.status', 'active')
        ->where(function ($q) {
            $q->whereNull('job_posts.expires_at')->orWhere('job_posts.expires_at', '>', now());
        })
        ->select(
            'companies.name as company_name',
            'companies.id as company_id',
            'companies.logo as company_logo',
            'job_posts.id',
            'job_posts.title',
            'job_posts.category',
            'job_posts.location',
            'job_posts.job_type',
            'job_posts.work_type'
        );

    if ($request->query('summary') !== '1') {
        $query->addSelect(
            'job_posts.salary_min',
            'job_posts.salary_max',
            'job_posts.description',
            'job_posts.responsibilities',
            'job_posts.requirements',
            'job_posts.skills',
            'job_posts.benefits',
            'job_posts.apply_url'
        );
    }

    // Filter Kategori
    if ($request->filled('category')) {
        $query->whereIn('job_posts.category', JobCategory::filterValues((array) $request->query('category')));
    }

    // Filter Lokasi
    if ($request->filled('location')) {
        $query->where('job_posts.location', 'like', '%'.$request->query('location').'%');
    }

    // Filter Tipe Pekerjaan (Full-time, Part-time, Contract)
    if ($request->filled('job_type')) {
        $query->whereIn(DB::raw('LOWER(job_posts.job_type)'), array_map('strtolower', (array) $request->query('job_type')));
    }

    // Filter Sistem/Metode Kerja (Remote, On-site, Hybrid)
    if ($request->filled('work_type')) {
        $query->whereIn(DB::raw('LOWER(job_posts.work_type)'), array_map('strtolower', (array) $request->query('work_type')));
    }

    if ($request->filled('created_from')) {
        $query->where('job_posts.created_at', '>=', $request->query('created_from').' 00:00:00');
    }
    if ($request->filled('created_to')) {
        $query->where('job_posts.created_at', '<', Carbon::parse($request->query('created_to'))->addDay()->toDateString().' 00:00:00');
    }

    // Pencarian berdasarkan judul lowongan.
    if ($request->filled('q')) {
        $searchTerm = '%'.$request->query('q').'%';
        $query->where('job_posts.title', 'like', $searchTerm);
    }

    // Sorting (Latest, Oldest, A-Z, Z-A)
    $sort = $request->query('sort', 'latest');
    match ($sort) {
        'oldest' => $query->orderBy('job_posts.created_at', 'asc'),
        'a-z' => $query->orderBy('job_posts.title', 'asc'),
        'z-a' => $query->orderBy('job_posts.title', 'desc'),
        default => $query->orderBy('job_posts.created_at', 'desc'),
    };

    $paging = $request->validate([
        'page' => ['sometimes', 'integer', 'min:1'],
        'limit' => ['sometimes', 'integer', 'between:1,50'],
    ]);
    $limit = (int) ($paging['limit'] ?? 15);
    $page = (int) ($paging['page'] ?? 1);
    $total = (clone $query)->count('job_posts.id');
    $data = $query->orderBy('job_posts.id')->offset(($page - 1) * $limit)->limit($limit)->get();

    return response()->json([
        'total' => $total,
        'data' => $data,
    ]);
});

// Form HTML Pengujian Post Job
Route::get('/job-posts/form', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);
    abort_unless(request()->user()?->role === 'employer', 403);

    $csrf = e(csrf_token() ?? '');
    $employerEmail = e(request()->user()->email);
    $categoryOptions = implode('', array_map(static fn (string $category): string => '<option value="'.e($category).'">'.e($category).'</option>', JobCategory::PREDEFINED));

    return response(<<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StartWork - Form Input Lowongan Kerja</title>
    <style>
        :root {
            --primary: #4f46e5;
            --primary-hover: #4338ca;
            --bg: #0f172a;
            --card-bg: #1e293b;
            --text-main: #f8fafc;
            --text-sub: #94a3b8;
            --border: #334155;
            --input-bg: #0f172a;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body {
            background-color: var(--bg);
            color: var(--text-main);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 2rem 1rem;
        }
        .container {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: 1rem;
            max-width: 640px;
            width: 100%;
            padding: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
        }
        .header {
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--border);
            padding-bottom: 1rem;
        }
        .header h1 { font-size: 1.5rem; font-weight: 700; color: #fff; }
        .header p { color: var(--text-sub); font-size: 0.875rem; margin-top: 0.25rem; }
        .badge {
            display: inline-block;
            background: rgba(79, 70, 229, 0.2);
            color: #818cf8;
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.2rem 0.5rem;
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        .form-group { margin-bottom: 1.25rem; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        label { display: block; font-size: 0.875rem; font-weight: 500; margin-bottom: 0.35rem; color: var(--text-sub); }
        input, textarea, select {
            width: 100%;
            padding: 0.75rem;
            background: var(--input-bg);
            border: 1px solid var(--border);
            border-radius: 0.5rem;
            color: #fff;
            font-size: 0.875rem;
            outline: none;
        }
        input:focus, textarea:focus, select:focus { border-color: var(--primary); }
        textarea { resize: vertical; min-height: 80px; }
        button {
            width: 100%;
            padding: 0.85rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 0.5rem;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover { background: var(--primary-hover); }
        .nav-links { margin-top: 1.5rem; text-align: center; font-size: 0.875rem; }
        .nav-links a { color: #818cf8; text-decoration: none; margin: 0 0.5rem; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Tambah Lowongan Kerja (Test Form)</h1>
            <p>Berdasarkan PRD StartWork: Lowongan Kerja Employer/Admin</p>
            <span class="badge">Employer: {$employerEmail}</span>
        </div>

        <form method="POST" action="/api/employer/job-posts">
            <input type="hidden" name="_token" value="{$csrf}">
            <div class="form-group">
                <label for="title">Judul Lowongan *</label>
                <input id="title" name="title" placeholder="Contoh: Senior Backend Engineer" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="location">Lokasi *</label>
                    <input id="location" name="location" placeholder="Jakarta / Remote" required>
                </div>
                <div class="form-group">
                    <label for="category">Kategori</label>
                    <select id="category" name="category"><option value="">Pilih kategori</option>{$categoryOptions}</select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="job_type">Tipe Pekerjaan *</label>
                    <input id="job_type" name="job_type" placeholder="Full-time, Part-time, Contract" required>
                </div>
                <div class="form-group">
                    <label for="work_type">Sistem Kerja *</label>
                    <input id="work_type" name="work_type" placeholder="Remote, On-site, Hybrid" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="salary_min">Gaji Minimum (Rp)</label>
                    <input id="salary_min" name="salary_min" type="number" placeholder="8000000">
                </div>
                <div class="form-group">
                    <label for="salary_max">Gaji Maksimum (Rp)</label>
                    <input id="salary_max" name="salary_max" type="number" placeholder="15000000">
                </div>
            </div>
            <div class="form-group">
                <label for="description">Deskripsi</label>
                <textarea id="description" name="description" placeholder="Deskripsi pekerjaan..."></textarea>
            </div>
            <button type="submit">Simpan Lowongan Kerja</button>
        </form>

        <div class="nav-links">
            <a href="/api/job-posts">Lihat /api/job-posts</a> &bull;
            <a href="/api/companies">Lihat /api/companies</a> &bull;
            <a href="/api/articles">Lihat /api/articles</a>
        </div>
    </div>
</body>
</html>
HTML);
})->middleware(['web', 'auth']);

// Detail Job Post
Route::get('/job-posts/{id}', function (string $id) {
    $job = DB::table('job_posts')
        ->leftJoin('companies', 'job_posts.company_id', '=', 'companies.id')
        ->where('job_posts.id', $id)
        ->where('job_posts.status', 'active')
        ->where(function ($q) {
            $q->whereNull('job_posts.expires_at')->orWhere('job_posts.expires_at', '>', now());
        })
        ->select(
            'job_posts.id',
            'job_posts.company_id',
            'job_posts.title',
            'job_posts.category',
            'job_posts.location',
            'job_posts.job_type',
            'job_posts.work_type',
            'job_posts.salary_min',
            'job_posts.salary_max',
            'job_posts.description',
            'job_posts.responsibilities',
            'job_posts.requirements',
            'job_posts.skills',
            'job_posts.benefits',
            'job_posts.apply_url',
            'job_posts.status',
            'job_posts.expires_at',
            'job_posts.created_at',
            'companies.name as company_name',
            'companies.location as company_location',
            'companies.logo as company_logo',
            'companies.website as company_website'
        )
        ->first();

    abort_if($job === null, 404, 'Lowongan tidak ditemukan');

    return response()->json(['data' => $job]);
});

Route::get('/job-posts/{id}/apply-now', function (string $id) {
    $job = DB::table('job_posts')->where('id', $id)->first();
    abort_if($job === null, 404, 'Lowongan tidak ditemukan');
    abort_if($job->status !== 'active' || empty($job->apply_url) || ($job->expires_at !== null && Carbon::parse($job->expires_at)->lessThanOrEqualTo(now())), 404, 'Link pendaftaran tidak tersedia');

    $email = str_starts_with(strtolower($job->apply_url), 'mailto:') ? substr($job->apply_url, 7) : $job->apply_url;
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return redirect()->away('https://mail.google.com/mail/?view=cm&fs=1&to='.rawurlencode($email));
    }

    if (preg_match('~\A(?:https?://)?wa\.me/[1-9][0-9]{5,15}\z~i', $job->apply_url)) {
        return redirect()->away('https://'.preg_replace('~\A(?:https?://)?~i', '', $job->apply_url));
    }

    $scheme = strtolower((string) parse_url($job->apply_url, PHP_URL_SCHEME));
    abort_unless(filter_var($job->apply_url, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true), 404);

    return redirect()->away($job->apply_url);
});

// Tambah Job Post (PRD 3.1 & 3.7)
Route::post('/job-posts', function (Request $request) {
    abort(410, 'Gunakan endpoint POST /api/employer/job-posts atau POST /api/admin/job-posts');
});

// Update Job Post
Route::put('/job-posts/{id}', function (Request $request, string $id) {
    abort(410, 'Gunakan endpoint PUT /api/employer/job-posts/{id} atau PUT /api/admin/job-posts/{id}');
});

Route::delete('/job-posts/{id}', function () {
    abort(410, 'Gunakan endpoint DELETE khusus role');
});

// ==========================================
// 3. PERUSAHAAN (COMPANIES) - PRD 4.1, 4.2
// ==========================================

Route::get('/companies', function (Request $request) {
    $input = $request->validate([
        'q' => ['sometimes', 'string', 'max:255'],
        'location' => ['sometimes', 'string', 'max:255'],
        'page' => ['sometimes', 'integer', 'min:1'],
        'limit' => ['sometimes', 'integer', 'between:1,50'],
        'sort' => ['sometimes', 'in:latest,oldest,a-z,z-a'],
    ]);
    $query = DB::table('companies')
        ->select('id', 'name', 'location', 'logo', 'website', 'contact_url', 'description');

    if ($request->filled('q')) {
        $term = '%'.$request->query('q').'%';
        $query->where(function ($sub) use ($term) {
            $sub->where('name', 'like', $term)
                ->orWhere('location', 'like', $term);
        });
    }

    if ($request->filled('location')) {
        $query->where('location', 'like', '%'.$request->query('location').'%');
    }

    $sort = $input['sort'] ?? 'latest';
    match ($sort) {
        'oldest' => $query->orderBy('created_at'),
        'a-z' => $query->orderBy('name'),
        'z-a' => $query->orderByDesc('name'),
        default => $query->orderByDesc('created_at'),
    };
    $query->orderBy('id');
    $total = (clone $query)->count();
    if (isset($input['page']) || isset($input['limit'])) {
        $limit = (int) ($input['limit'] ?? 15);
        $query->offset(((int) ($input['page'] ?? 1) - 1) * $limit)->limit($limit);
    }

    return response()->json(['total' => $total, 'data' => $query->get()]);
});

Route::get('/companies/{id}', function (string $id) {
    $company = DB::table('companies')->where('id', $id)
        ->select('id', 'name', 'location', 'logo', 'website', 'contact_url', 'description')->first();
    abort_if(! $company, 404, 'Perusahaan tidak ditemukan');

    // Sertakan Open Positions perusahaan tersebut (PRD 4.1)
    $openPositions = DB::table('job_posts')
        ->where('company_id', $id)
        ->where('status', 'active')
        ->where(function ($q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        })
        ->select('id', 'company_id', 'title', 'category', 'location', 'job_type', 'work_type',
            'salary_min', 'salary_max', 'description', 'apply_url', 'expires_at')
        ->get();

    return response()->json([
        'data' => $company,
        'open_positions' => $openPositions,
    ]);
});

Route::get('/companies/{id}/logo', function (string $id) {
    $company = DB::table('companies')->where('id', $id)->first();
    abort_if($company === null || empty($company->logo), 404, 'Logo perusahaan tidak ditemukan');
    abort_if(basename($company->logo) !== $company->logo, 404);

    $path = "company-logos/{$id}/{$company->logo}";
    abort_unless(Storage::disk('public')->exists($path), 404);

    return Storage::disk('public')->response($path);
});

Route::post('/companies', function () {
    abort(410, 'Gunakan endpoint POST /api/employer/company atau /api/admin/companies');
});

// ==========================================
// 4. LAMARAN KERJA (APPLICATIONS) - PRD 3.6, 7.6
// ==========================================

require __DIR__.'/secure_jobseeker.php';

// Detail profil jobseeker: skills wajib, empat bagian lain boleh kosong.
Route::middleware(['web', 'auth'])->group(function () {
    $tables = [
        'work_experiences' => [
            'job_type', 'job_title', 'company', 'start_date',
            'end_date', 'key_responsibilities',
        ],
        'organization_experiences' => [
            'organization_name', 'role', 'start_date', 'end_date', 'description',
        ],
        'education_histories' => [
            'level', 'institution', 'major', 'start_date', 'end_date',
        ],
        'certificates' => ['name', 'file_url'],
        'skills' => ['name'],
    ];

    $ownProfile = static function (Request $request): object {
        abort_unless($request->user()?->role === 'jobseeker', 403);

        $profile = DB::table('jobseeker_profiles')
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->first();

        abort_if(! $profile, 404, 'Buat profil jobseeker terlebih dahulu');

        return $profile;
    };

    Route::get('/jobseeker/profile/details', function (Request $request) use ($tables, $ownProfile) {
        $profile = $ownProfile($request);
        $data = [];

        foreach ($tables as $table => $columns) {
            $data[$table] = DB::table($table)
                ->where('profile_id', $profile->id)
                ->orderBy('created_at')
                ->get();
        }
        $data['certificates']->each(function (object $certificate): void {
            $certificate->file_size = $certificate->file_path && JobseekerDocument::disk()->exists($certificate->file_path)
                ? JobseekerDocument::disk()->size($certificate->file_path) : null;
        });

        return response()->json([
            'profile_id' => $profile->id,
            'complete' => $data['skills']->isNotEmpty(),
            'data' => $data,
        ]);
    });

    Route::match(['post', 'put'], '/jobseeker/profile/details', function (Request $request) use ($tables, $ownProfile) {
        $profile = $ownProfile($request);

        if (is_array($request->input('skills'))) {
            $request->merge(['skills' => array_map(
                fn ($skill) => is_string($skill) ? ['name' => $skill] : $skill,
                $request->input('skills')
            )]);
        }

        $input = $request->validate([
            'skills' => ['required', 'array', 'min:1'],
            'skills.*' => ['required', 'array'],
            'skills.*.id' => ['nullable', 'uuid'],
            'skills.*.name' => ['required', 'string', 'max:255'],

            'work_experiences' => ['nullable', 'array'],
            'work_experiences.*' => ['array'],
            'work_experiences.*.job_type' => ['nullable', 'string', 'max:255'],
            'work_experiences.*.job_title' => ['required', 'string', 'max:255'],
            'work_experiences.*.company' => ['required', 'string', 'max:255'],
            'work_experiences.*.start_date' => ['required', 'date'],
            'work_experiences.*.end_date' => ['nullable', 'date'],
            'work_experiences.*.key_responsibilities' => ['nullable', 'string'],

            'organization_experiences' => ['nullable', 'array'],
            'organization_experiences.*' => ['array'],
            'organization_experiences.*.organization_name' => ['nullable', 'string', 'max:255'],
            'organization_experiences.*.role' => ['nullable', 'string', 'max:255'],
            'organization_experiences.*.start_date' => ['nullable', 'date'],
            'organization_experiences.*.end_date' => ['nullable', 'date'],
            'organization_experiences.*.description' => ['nullable', 'string'],

            'education_histories' => ['nullable', 'array'],
            'education_histories.*' => ['array'],
            'education_histories.*.level' => ['nullable', 'string', 'max:255'],
            'education_histories.*.institution' => ['nullable', 'string', 'max:255'],
            'education_histories.*.major' => ['nullable', 'string', 'max:255'],
            'education_histories.*.start_date' => ['nullable', 'date'],
            'education_histories.*.end_date' => ['nullable', 'date'],

            'certificates' => ['nullable', 'array'],
            'certificates.*' => ['array'],
            'certificates.*.name' => ['nullable', 'string', 'max:255'],
            'certificates.*.file_url' => ['nullable', 'string', 'max:255'],
        ]);

        $existingSkills = DB::table('skills')->where('profile_id', $profile->id)->get()->keyBy('id');
        $seenNames = [];
        $seenIds = [];
        foreach ($input['skills'] as $index => &$skill) {
            $skill['name'] = Str::lower(trim($skill['name']));
            if ($skill['name'] === '') {
                throw ValidationException::withMessages(["skills.$index.name" => 'Isi nama skill, atau hapus chip kosong ini.']);
            }
            if (isset($seenNames[$skill['name']])) {
                throw ValidationException::withMessages(["skills.$index.name" => 'Skill ini sudah ada. Ubah nama atau hapus salah satunya.']);
            }
            $seenNames[$skill['name']] = true;
            if (isset($skill['id'])) {
                if (! $existingSkills->has($skill['id']) || isset($seenIds[$skill['id']])) {
                    throw ValidationException::withMessages(["skills.$index.id" => 'Skill tidak valid.']);
                }
                $seenIds[$skill['id']] = true;
            }
        }
        unset($skill);

        if (array_key_exists('certificates', $input)) {
            abort_if(DB::table('certificates')->where('profile_id', $profile->id)->whereNotNull('file_path')->exists(), 409, 'Kelola sertifikat terunggah melalui formulir sertifikat');
        }

        DB::transaction(function () use ($profile, $input, $tables, $existingSkills): void {
            $keptIds = [];
            foreach ($input['skills'] as &$skill) {
                if (! isset($skill['id'])) {
                    $match = $existingSkills->first(fn ($row) => Str::lower(trim($row->name ?? '')) === $skill['name'] && ! in_array($row->id, $keptIds, true));
                    $skill['id'] = $match?->id ?? (string) Str::uuid();
                }
                $keptIds[] = $skill['id'];
            }
            unset($skill);
            DB::table('skills')->where('profile_id', $profile->id)->whereNotIn('id', $keptIds)->delete();
            foreach ($input['skills'] as $skill) {
                if ($existingSkills->has($skill['id']) && $existingSkills[$skill['id']]->name !== $skill['name']) {
                    DB::table('skills')->where('id', $skill['id'])->update(['name' => (string) Str::uuid()]);
                }
            }
            foreach ($input['skills'] as $skill) {
                if ($existingSkills->has($skill['id'])) {
                    if ($existingSkills[$skill['id']]->name !== $skill['name']) {
                        DB::table('skills')->where('id', $skill['id'])->update(['name' => $skill['name'], 'updated_at' => now()]);
                    }
                } else {
                    DB::table('skills')->insert(['id' => $skill['id'], 'profile_id' => $profile->id, 'name' => $skill['name'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            foreach ($tables as $table => $columns) {
                if ($table === 'skills') {
                    continue;
                }
                if ($table === 'certificates' && ! array_key_exists('certificates', $input)) {
                    continue;
                }
                DB::table($table)->where('profile_id', $profile->id)->delete();

                foreach ($input[$table] ?? [] as $entry) {
                    $row = [
                        'id' => (string) Str::uuid(),
                        'profile_id' => $profile->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    foreach ($columns as $column) {
                        $row[$column] = $entry[$column] ?? null;
                    }

                    DB::table($table)->insert($row);
                }
            }
        });

        return response()->json([
            'message' => 'Detail profil tersimpan',
            'profile_id' => $profile->id,
        ]);
    });

    Route::delete('/jobseeker/profile/details/{section}', function (Request $request, string $section) use ($ownProfile) {
        abort_unless(in_array($section, [
            'work_experiences',
            'organization_experiences',
            'education_histories',
            'certificates',
        ], true), 404);

        $profile = $ownProfile($request);
        $paths = $section === 'certificates' ? DB::table($section)->where('profile_id', $profile->id)->whereNotNull('file_path')->pluck('file_path') : collect();
        $deleted = DB::table($section)->where('profile_id', $profile->id)->delete();
        $paths->each(fn (string $path) => JobseekerDocument::ownedPath($path, 'certificates', $profile->user_id) ? JobseekerDocument::disk()->delete($path) : false);

        return response()->json(['deleted' => $deleted]);
    });
});

// ==========================================
// 5. ARTIKEL / BLOG (PRD 3.3, 4.1, 4.3)
// ==========================================

// Daftar Artikel Publik (Hanya yang berstatus 'published' - PRD 4.3)
Route::get('/articles', function () {
    $articles = DB::table('articles')
        ->join('users', 'articles.author_id', '=', 'users.id')
        ->where('articles.status', 'published')
        ->select(
            'articles.id',
            'articles.title',
            'articles.cover_image',
            'articles.content',
            'articles.published_at',
            'users.full_name as author_name'
        )
        ->orderBy('articles.published_at', 'desc')
        ->get();

    return response()->json([
        'total' => $articles->count(),
        'data' => $articles,
    ]);
});

// Detail Artikel
Route::get('/articles/{id}', function (string $id) {
    $article = DB::table('articles')
        ->join('users', 'articles.author_id', '=', 'users.id')
        ->where('articles.id', $id)
        ->where('articles.status', 'published')
        ->select('articles.*', 'users.full_name as author_name')
        ->first();

    abort_if(! $article, 404, 'Artikel tidak ditemukan');

    return response()->json(['data' => $article]);
});

require __DIR__.'/secure_articles.php';

// ==========================================
// 6. PACKAGES & SUBSCRIPTIONS (PRD 3.7 & Database.md)
// ==========================================

// Katalog Package (Basic: Rp 99.000, Standard: Rp 149.000, Premium: Rp 239.000 - PRD 3.7)
Route::get('/packages', function () {
    $packages = DB::table('packages')->where('is_active', true)->get();

    return response()->json([
        'total' => $packages->count(),
        'data' => $packages,
    ]);
});

Route::post('/admin/companies/{companyId}/grant-trial', function (Request $request, string $companyId) {
    abort_unless($request->user()->role === 'admin', 403);
    $input = $request->validate([
        'package_id' => ['required', 'uuid'],
        'starts_at' => ['missing'], 'expires_at' => ['missing'],
        'quota_total' => ['missing'], 'quota_used' => ['missing'],
        'source' => ['missing'], 'status' => ['missing'], 'granted_by_admin_id' => ['missing'],
    ]);

    return DB::transaction(function () use ($request, $companyId, $input) {
        $company = DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
        abort_if($company === null, 404, 'Perusahaan tidak ditemukan');
        abort_unless(DB::table('users')->where('id', $company->owner_user_id)->where('role', 'employer')->exists(),
            409, 'Trial hanya untuk perusahaan Employer');
        abort_if(DB::table('company_subscriptions')->where('company_id', $companyId)->exists(),
            409, 'Perusahaan sudah memiliki riwayat subscription');

        $package = DB::table('packages')->where('id', $input['package_id'])->where('name', 'Basic')->first();
        abort_if($package === null, 422, 'Paket Basic diperlukan');

        $startsAt = now();
        $id = (string) Str::uuid();
        DB::table('company_subscriptions')->insert([
            'id' => $id,
            'company_id' => $companyId,
            'package_id' => $package->id,
            'source' => 'admin_trial',
            'change_type' => 'trial',
            'status' => 'active',
            'quota_total' => 10,
            'quota_used' => 0,
            'price_snapshot' => 0,
            'starts_at' => $startsAt,
            'expires_at' => $startsAt->copy()->addDays(15),
            'granted_by_admin_id' => $request->user()->id,
            'created_at' => $startsAt,
            'updated_at' => $startsAt,
        ]);

        return response()->json([
            'message' => 'Trial 15 hari berhasil diberikan',
            'data' => DB::table('company_subscriptions')->where('id', $id)->first(),
        ], 201);
    });
})->middleware(['web', 'auth']);

Route::post('/admin/companies/{companyId}/revoke-trial', function (Request $request, string $companyId, SubscriptionPurchases $purchases) {
    abort_unless($request->user()->role === 'admin', 403);
    $input = $request->validate(['reason' => ['required', 'string', 'max:500']]);

    return DB::transaction(function () use ($request, $companyId, $input, $purchases) {
        DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
        $trial = DB::table('company_subscriptions')->where('company_id', $companyId)
            ->where('source', 'admin_trial')->lockForUpdate()->first();
        abort_if($trial === null, 404, 'Trial tidak ditemukan');
        abort_unless($trial->status === 'active' && Carbon::parse($trial->starts_at)->lessThanOrEqualTo(now())
            && Carbon::parse($trial->expires_at)->isFuture(), 409, 'Trial tidak aktif');

        DB::table('company_subscriptions')->where('id', $trial->id)->update([
            'status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $request->user()->id,
            'revocation_reason' => $input['reason'], 'quota_used' => 0, 'updated_at' => now(),
        ]);
        DB::table('job_posts')->where('subscription_id', $trial->id)->where('status', 'active')->update([
            'status' => 'inactive', 'inactive_reason' => 'Trial diakhiri oleh admin', 'updated_at' => now(),
        ]);
        $purchases->activateForCompany($companyId);

        return response()->json(['message' => 'Trial berhasil diakhiri']);
    });
})->middleware(['web', 'auth']);

$applyUrlRule = static function (string $attribute, mixed $value, Closure $fail): void {
    if (! is_string($value)) {
        $fail('Link pendaftaran tidak valid.');

        return;
    }

    if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
        return;
    }

    if (preg_match('~\A(?:https?://)?wa\.me/[1-9][0-9]{5,15}\z~i', $value)) {
        return;
    }

    if (str_starts_with(strtolower($value), 'mailto:')) {
        if (filter_var(substr($value, 7), FILTER_VALIDATE_EMAIL)) {
            return;
        }
    } elseif (
        filter_var($value, FILTER_VALIDATE_URL)
        && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)
    ) {
        return;
    }

    $fail('Kontak pendaftaran harus berupa alamat email, wa.me/nomor, atau URL HTTP(S).');
};

Route::middleware(['web', 'auth'])->prefix('admin')->group(function () use ($applyUrlRule) {
    Route::post('/companies', function (Request $request) {
        abort_unless($request->user()->role === 'admin', 403);

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'logo' => ['missing'],
            'website' => ['nullable', 'url', 'max:255'],
            'contact_url' => ['nullable', 'url', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        abort_if(
            DB::table('companies')->where('name', $input['name'])->where('owner_user_id', $request->user()->id)->exists(),
            409,
            'Perusahaan sudah terdaftar; pilih perusahaan yang ada'
        );

        $companyId = (string) Str::uuid();
        DB::table('companies')->insert([
            'id' => $companyId,
            'owner_user_id' => $request->user()->id,
            'created_by' => $request->user()->id,
            'name' => $input['name'],
            'location' => $input['location'],
            'logo' => null,
            'website' => $input['website'] ?? null,
            'contact_url' => $input['contact_url'] ?? null,
            'description' => $input['description'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Perusahaan berhasil dibuat oleh admin',
            'data' => DB::table('companies')->where('id', $companyId)->first(),
        ], 201);
    });

    Route::post('/companies/{companyId}/logo', function (Request $request, string $companyId) {
        abort_unless($request->user()->role === 'admin', 403);

        $company = DB::table('companies')
            ->leftJoin('users as owners', 'companies.owner_user_id', '=', 'owners.id')
            ->where('companies.id', $companyId)
            ->where(function ($query) use ($request): void {
                $query->where('companies.owner_user_id', $request->user()->id)
                    ->orWhere('owners.role', 'employer');
            })->select('companies.*')
            ->first();
        abort_if($company === null, 404, 'Perusahaan tidak ditemukan');

        $input = $request->validate([
            'logo' => ['required', ...WebpImage::rules()],
        ]);

        $path = WebpImage::store($input['logo'], "company-logos/{$companyId}", 'logo', maxDimension: 512);
        try {
            $updated = DB::table('companies')->where('id', $companyId)->update([
                'logo' => basename($path),
                'updated_at' => now(),
            ]);
            abort_unless($updated === 1, 404);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }
        if ($company->logo && basename($company->logo) === $company->logo) {
            Storage::disk('public')->delete("company-logos/{$companyId}/{$company->logo}");
        }

        return response()->json([
            'message' => 'Logo perusahaan tersimpan',
            'data' => DB::table('companies')->where('id', $companyId)->first(),
        ]);
    });

    Route::post('/companies/{companyId}/assign-employer', function () {
        abort(410, 'Company admin dan employer memiliki alur terpisah');
    });

    $createJobPost = function (Request $request, ?string $companyId = null) use ($applyUrlRule) {
        abort_unless($request->user()->role === 'admin', 403);

        $input = $request->validate([
            'company_id' => $companyId === null ? ['required', 'uuid'] : ['missing'],
            'title' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'job_type' => ['required', 'string', 'max:255'],
            'work_type' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'salary_max' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'responsibilities' => ['nullable', 'string'],
            'requirements' => ['nullable', 'string'],
            'skills' => ['nullable', 'string'],
            'benefits' => ['nullable', 'string'],
            'expires_at' => ['nullable', 'date'],
            'apply_url' => ['nullable', 'string', 'max:2048', $applyUrlRule],
        ]);

        $selectedCompanyId = $companyId ?? $input['company_id'];
        abort_unless(DB::table('companies')->where('id', $selectedCompanyId)
            ->where('owner_user_id', $request->user()->id)->exists(), 404);

        $category = isset($input['category']) ? JobCategory::forAdmin($input['category']) : 'Others';
        JobCategory::save($category);
        $jobId = (string) Str::uuid();
        DB::table('job_posts')->insert([
            'id' => $jobId,
            'company_id' => $selectedCompanyId,
            'posted_by' => $request->user()->id,
            'subscription_id' => null,
            'title' => $input['title'],
            'category' => $category,
            'location' => $input['location'],
            'job_type' => $input['job_type'],
            'work_type' => $input['work_type'],
            'salary_min' => $input['salary_min'] ?? null,
            'salary_max' => $input['salary_max'] ?? null,
            'description' => $input['description'] ?? null,
            'responsibilities' => $input['responsibilities'] ?? null,
            'requirements' => $input['requirements'] ?? null,
            'skills' => $input['skills'] ?? null,
            'benefits' => $input['benefits'] ?? null,
            'apply_url' => $input['apply_url'] ?? null,
            'status' => 'active',
            'expires_at' => isset($input['expires_at'])
                ? Carbon::parse($input['expires_at'])->utc()->format('Y-m-d H:i:s')
                : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Lowongan berhasil dibuat oleh admin',
            'data' => DB::table('job_posts')->where('id', $jobId)->first(),
        ], 201);
    };

    Route::post('/job-posts', $createJobPost);
    Route::post('/companies/{companyId}/job-posts', $createJobPost);

    Route::put('/job-posts/{id}', function (Request $request, string $id) use ($applyUrlRule) {
        abort_unless($request->user()->role === 'admin', 403);

        $job = DB::table('job_posts')
            ->join('companies', 'job_posts.company_id', '=', 'companies.id')
            ->join('users as posters', 'job_posts.posted_by', '=', 'posters.id')
            ->where('job_posts.id', $id)
            ->where(function ($query) use ($request): void {
                $query->where(function ($owned) use ($request): void {
                    $owned->where('job_posts.posted_by', $request->user()->id)
                        ->where('companies.owner_user_id', $request->user()->id);
                })->orWhere(function ($employer): void {
                    $employer->where('posters.role', 'employer')
                        ->whereColumn('companies.owner_user_id', 'job_posts.posted_by');
                });
            })
            ->select('job_posts.*', 'posters.role as poster_role')
            ->first();
        abort_if($job === null, 404, 'Lowongan tidak ditemukan');

        $input = $request->validate([
            'id' => ['missing'],
            'company_id' => ['missing'],
            'posted_by' => ['missing'],
            'subscription_id' => ['missing'],
            'inactive_reason' => ['missing'],
            'created_at' => ['missing'],
            'updated_at' => ['missing'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
            'job_type' => ['sometimes', 'required', 'string', 'max:255'],
            'work_type' => ['sometimes', 'required', 'string', 'max:255'],
            'salary_min' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'salary_max' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'description' => ['sometimes', 'nullable', 'string'],
            'responsibilities' => ['sometimes', 'nullable', 'string'],
            'requirements' => ['sometimes', 'nullable', 'string'],
            'skills' => ['sometimes', 'nullable', 'string'],
            'benefits' => ['sometimes', 'nullable', 'string'],
            'status' => ['missing'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'apply_url' => [$job->poster_role === 'employer' ? 'missing' : 'sometimes', 'nullable', 'string', 'max:2048', $applyUrlRule],
        ]);

        if ($job->status === 'active' && array_key_exists('expires_at', $input)) {
            abort_if($input['expires_at'] === null || Carbon::parse($input['expires_at'])->lessThanOrEqualTo(now()),
                422, 'expires_at lowongan aktif harus di masa depan');
            if ($job->subscription_id !== null) {
                $subscriptionExpiry = DB::table('company_subscriptions')->where('id', $job->subscription_id)->value('expires_at');
                abort_if($subscriptionExpiry !== null && Carbon::parse($input['expires_at'])->greaterThan($subscriptionExpiry),
                    422, 'expires_at lowongan melewati masa subscription');
            }
        }
        if (isset($input['expires_at'])) {
            $input['expires_at'] = Carbon::parse($input['expires_at'])->utc()->format('Y-m-d H:i:s');
        }
        if (isset($input['category'])) {
            $input['category'] = JobCategory::forAdmin($input['category'], 'category', $job->category);
            JobCategory::save($input['category']);
        }
        $input['updated_at'] = now();
        DB::table('job_posts')->where('id', $id)->update($input);

        return response()->json([
            'message' => 'Lowongan diperbarui',
            'data' => DB::table('job_posts')->where('id', $id)->first(),
        ]);
    });

    Route::get('/applicants', function (Request $request) {
        abort_unless($request->user()->role === 'admin', 403);

        $filters = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'company_id' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = DB::table('applications')
            ->join('jobseeker_profiles', 'applications.profile_id', '=', 'jobseeker_profiles.id')
            ->join('job_posts', 'applications.job_posts_id', '=', 'job_posts.id')
            ->join('companies', 'job_posts.company_id', '=', 'companies.id')
            ->select(
                'applications.id as application_id',
                'applications.status',
                'applications.applied_at',
                'jobseeker_profiles.user_id',
                'jobseeker_profiles.full_name as applicant_name',
                'companies.id as company_id',
                'companies.name as company_name',
                'job_posts.id as job_id',
                'job_posts.title as job_title'
            );

        if (! empty($filters['name'])) {
            $query->where('jobseeker_profiles.full_name', 'like', '%'.$filters['name'].'%');
        }
        if (! empty($filters['company_id'])) {
            $query->where('companies.id', $filters['company_id']);
        }

        $total = $query->count();
        $limit = $filters['limit'] ?? 15;
        $page = $filters['page'] ?? 1;
        $applicants = $query->orderByDesc('applications.applied_at')
            ->orderBy('applications.id')
            ->skip(($page - 1) * $limit)->take($limit)->get();

        return response()->json([
            'total' => $total,
            'data' => $applicants,
        ]);
    });
});

// Registrasi employer: akun dibuat pada tabel users yang sudah digunakan aplikasi.
Route::post('/employer/register', function (Request $request) {
    $googleRegistration = $request->input('registration_method') === 'google';
    $pendingGoogle = $googleRegistration ? GoogleRegistration::pending($request, 'employer') : null;
    abort_if($googleRegistration && $pendingGoogle === null, 422, 'Sesi Google berakhir. Masuk dengan Google lagi.');

    $input = $request->validate([
        'full_name' => ['required', 'string', 'max:255'],
        'phone' => ['required', new IndonesianPhone],
        'email' => ['required', 'email', 'max:255', ...($googleRegistration ? [Rule::in([$pendingGoogle['email']])] : []), 'unique:users,email'],
        'password' => $googleRegistration ? ['missing'] : ['required', 'confirmed', Password::min(8)],
    ]);

    $user = DB::transaction(function () use ($input, $googleRegistration, $pendingGoogle): User {
        abort_if($googleRegistration && (User::where('google_id', $pendingGoogle['id'])->exists()
            || User::whereRaw('LOWER(email) = ?', [$pendingGoogle['email']])->exists()),
            409, 'Akun sudah terdaftar. Masuk dahulu untuk menghubungkan Google.');

        $user = User::create([
            'full_name' => $input['full_name'],
            'phone' => $input['phone'],
            'email' => $input['email'],
            'password_hash' => $googleRegistration ? null : Hash::make($input['password']),
            'role' => 'employer',
        ]);

        if ($googleRegistration) {
            $user->google_id = $pendingGoogle['id'];
            $user->email_verified_at = now();
            $user->save();
        }

        return $user;
    });

    $request->session()->forget('google_oauth_registration');
    event(new Registered($user));
    Auth::login($user);
    $request->session()->regenerate();

    return response()->json([
        'message' => 'Akun employer berhasil dibuat',
        'data' => [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'role' => $user->role,
        ],
    ], 201);
})->middleware(['web', 'guest']);

Route::middleware(['web', 'auth', 'employer'])->prefix('employer')->group(function () {
    Route::get('/company', function (Request $request) {
        abort_unless($request->user()->role === 'employer', 403);

        $company = DB::table('companies')
            ->where('owner_user_id', $request->user()->id)
            ->first();
        abort_if($company === null, 404, 'Employer belum terhubung ke perusahaan');

        return response()->json(['data' => $company]);
    });

    Route::get('/job-posts', function (Request $request) {
        abort_unless($request->user()->role === 'employer', 403);

        $company = DB::table('companies')
            ->where('owner_user_id', $request->user()->id)
            ->first();
        abort_if($company === null, 404, 'Employer belum terhubung ke perusahaan');

        $jobs = DB::table('job_posts')
            ->where('company_id', $company->id)
            ->where('posted_by', $request->user()->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'company' => $company,
            'total' => $jobs->count(),
            'data' => $jobs,
        ]);
    });

    Route::post('/company', function (Request $request) {
        abort_unless($request->user()->role === 'employer', 403);

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'logo' => ['missing'],
            'website' => ['nullable', 'url', 'max:255'],
            'contact_url' => ['nullable', 'url', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        return DB::transaction(function () use ($request, $input) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            abort_if(DB::table('companies')->where('owner_user_id', $request->user()->id)->exists(),
                409, 'Employer ini sudah memiliki perusahaan');

            $id = (string) Str::uuid();
            DB::table('companies')->insert([
                'id' => $id,
                'owner_user_id' => $request->user()->id,
                'created_by' => $request->user()->id,
                'name' => $input['name'],
                'location' => $input['location'],
                'logo' => null,
                'website' => $input['website'] ?? null,
                'contact_url' => $input['contact_url'] ?? null,
                'description' => $input['description'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'message' => 'Perusahaan berhasil dibuat',
                'data' => DB::table('companies')->where('id', $id)->first(),
            ], 201);
        });
    });

    Route::get('/applications', function (Request $request) {
        abort_unless($request->user()->role === 'employer', 403);

        $filters = $request->validate([
            'job_id' => ['sometimes', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = DB::table('applications')
            ->join('job_posts', 'applications.job_posts_id', '=', 'job_posts.id')
            ->join('companies', 'job_posts.company_id', '=', 'companies.id')
            ->join('jobseeker_profiles', 'applications.profile_id', '=', 'jobseeker_profiles.id')
            ->where('companies.owner_user_id', $request->user()->id)
            ->where('job_posts.posted_by', $request->user()->id)
            ->select(
                'applications.id as application_id',
                'applications.status',
                'applications.applied_at',
                'job_posts.id as job_id',
                'job_posts.title as job_title',
                'jobseeker_profiles.full_name as applicant_name'
            );

        if ($request->filled('job_id')) {
            $query->where('job_posts.id', $request->query('job_id'));
        }

        $total = $query->count();
        $limit = $filters['limit'] ?? 15;
        $page = $filters['page'] ?? 1;
        $applications = $query->orderByDesc('applications.applied_at')
            ->orderByDesc('applications.id')
            ->skip(($page - 1) * $limit)->take($limit)->get();

        return response()->json([
            'total' => $total,
            'data' => $applications,
        ]);
    });

    Route::get('/applications/{id}', function (Request $request, string $id) {
        abort_unless($request->user()->role === 'employer', 403);

        $application = DB::table('applications')
            ->join('job_posts', 'applications.job_posts_id', '=', 'job_posts.id')
            ->join('companies', 'job_posts.company_id', '=', 'companies.id')
            ->join('jobseeker_profiles', 'applications.profile_id', '=', 'jobseeker_profiles.id')
            ->where('applications.id', $id)
            ->where('companies.owner_user_id', $request->user()->id)
            ->where('job_posts.posted_by', $request->user()->id)
            ->select(
                'applications.id as application_id',
                'applications.status',
                'applications.applied_at',
                DB::raw('CASE WHEN applications.cv_file IS NULL THEN 0 ELSE 1 END as has_cv'),
                'job_posts.id as job_id',
                'job_posts.title as job_title',
                'jobseeker_profiles.full_name',
                'jobseeker_profiles.domicile',
                'jobseeker_profiles.birth_date',
                'jobseeker_profiles.gender',
                'jobseeker_profiles.last_education',
                'jobseeker_profiles.portfolio_link'
            )
            ->first();

        abort_if(! $application, 404, 'Lamaran tidak ditemukan');

        return response()->json(['data' => $application]);
    });

    Route::put('/applications/{id}/status', function (Request $request, string $id) {
        abort_unless($request->user()->role === 'employer', 403);

        $input = $request->validate([
            'status' => ['required', 'in:in_process,accepted,rejected'],
        ]);

        $application = DB::table('applications')
            ->join('job_posts', 'applications.job_posts_id', '=', 'job_posts.id')
            ->join('companies', 'job_posts.company_id', '=', 'companies.id')
            ->where('applications.id', $id)
            ->where('companies.owner_user_id', $request->user()->id)
            ->where('job_posts.posted_by', $request->user()->id)
            ->select('applications.id', 'applications.status')
            ->first();

        abort_if(! $application, 404, 'Lamaran tidak ditemukan');

        $allowed = match ($application->status) {
            'submitted' => ['in_process', 'accepted', 'rejected'],
            'in_process' => ['accepted', 'rejected'],
            default => [],
        };

        abort_unless(
            in_array($input['status'], $allowed, true),
            409,
            'Perubahan status lamaran tidak diizinkan'
        );

        $updated = DB::table('applications')
            ->where('id', $id)
            ->where('status', $application->status)
            ->update([
                'status' => $input['status'],
                'updated_at' => now(),
            ]);

        abort_if($updated !== 1, 409, 'Status lamaran telah berubah; muat ulang data');

        return response()->json([
            'message' => 'Status lamaran berhasil diperbarui',
            'data' => DB::table('applications')
                ->where('id', $id)
                ->select('id', 'status', 'updated_at')
                ->first(),
        ]);
    });
});

require __DIR__.'/job_status.php';
require __DIR__.'/secure_management.php';
