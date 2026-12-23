<?php

namespace App\Livewire;

use App\Jobs\ReanalyseBasicCvs;
use App\Jobs\ReapplyDictionary;
use App\Models\ActivityLog;
use App\Models\AiUsage;
use App\Models\Category;
use App\Models\CvFile;
use App\Models\FunctionSynonym;
use App\Models\JobFunction;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Settings extends Component
{
    use WithPagination;

    public const TABS = ['users' => 'Users', 'functions' => 'Functions and synonyms', 'categories' => 'Categories', 'weights' => 'Score weights', 'ai' => 'AI', 'limits' => 'Upload limits', 'retention' => 'Data retention', 'activity' => 'Activity log'];

    #[Url(except: 'users')]
    public string $tab = 'users';

    public array $user = ['id' => null, 'name' => '', 'email' => '', 'password' => '', 'role' => 'HR'];

    public array $weights = [];

    public array $limits = [];

    public bool $aiEnabled = true;

    public string $aiModel = '';

    public string $retention = '0';

    public string $functionName = '';

    public string $categoryName = '';

    public array $newTerms = [];

    public function boot(): void
    {
        $this->authorize('manage settings');
    }

    public function mount(): void
    {
        $this->weights = Setting::read('weights');
        $this->limits = Setting::read('limits');
        $this->aiEnabled = (bool) Setting::read('ai_enabled');
        $this->aiModel = (string) Setting::read('ai_model');
        $this->retention = (string) Setting::read('retention_months');
    }

    public function show(string $tab): void
    {
        $this->tab = isset(self::TABS[$tab]) ? $tab : 'users';
        $this->resetPage();
    }

    private function saved(string $what): void
    {
        ActivityLog::record('Changed settings', null, $what);
        $this->dispatch('toast', text: 'Saved.');
    }

    // Users

    public function editUser(int $id): void
    {
        $user = User::findOrFail($id);
        $this->user = ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'password' => '', 'role' => $user->getRoleNames()->first() ?? 'Viewer'];
        $this->resetValidation();
    }

    public function newUser(): void
    {
        $this->reset('user');
        $this->resetValidation();
    }

    public function saveUser(): void
    {
        $id = $this->user['id'] ?? null;
        $this->validate([
            'user.name' => 'required|string|max:200', 'user.email' => ['required', 'email', 'max:200', Rule::unique('users', 'email')->ignore($id)],
            'user.password' => [$id ? 'nullable' : 'required', Password::defaults()], 'user.role' => 'required|in:Admin,HR,Manager,Viewer',
        ], attributes: ['user.name' => 'name', 'user.email' => 'email', 'user.password' => 'password', 'user.role' => 'role']);

        $user = $id ? User::findOrFail($id) : new User;
        if ($id && $this->user['role'] !== 'Admin' && $this->isLastAdmin($user)) {
            $this->addError('user.role', 'This is the only active Admin. Make someone else Admin first.');

            return;
        }
        $user->fill(['name' => $this->user['name'], 'email' => $this->user['email']]);
        if (filled($this->user['password'])) {
            $user->password = $this->user['password'];
        }
        $user->save();
        $user->syncRoles([$this->user['role']]);
        $this->newUser();
        $this->saved('user');
    }

    public function toggleUser(int $id): void
    {
        $user = User::findOrFail($id);
        if ($user->is_active && $this->isLastAdmin($user)) {
            $this->dispatch('toast', text: 'This is the only active Admin, so it cannot be switched off.', type: 'error');

            return;
        }
        $user->update(['is_active' => ! $user->is_active]);
        $this->saved('user');
    }

    private function isLastAdmin(User $user): bool
    {
        return $user->hasRole('Admin') && User::role('Admin')->where('is_active', true)->whereKeyNot($user->id)->doesntExist();
    }

    // Functions and synonyms

    public function addFunction(): void
    {
        $this->validate(['functionName' => 'required|string|max:60']);
        $slug = Str::slug($this->functionName, '_');
        if ($slug === '' || JobFunction::where('slug', $slug)->exists()) {
            $this->addError('functionName', 'This function already exists or has no letters in its name.');

            return;
        }
        JobFunction::create(['name' => $this->functionName, 'slug' => $slug])->synonyms()->create(['term' => mb_strtolower($this->functionName)]);
        $this->functionName = '';
        $this->saved('job function');
    }

    public function addTerm(int $functionId): void
    {
        $term = mb_strtolower(Str::squish((string) ($this->newTerms[$functionId] ?? '')));
        if (mb_strlen($term) < 2 || mb_strlen($term) > 100) {
            $this->dispatch('toast', text: 'Enter a word or phrase of at least 2 letters.', type: 'warning');

            return;
        }
        JobFunction::findOrFail($functionId)->synonyms()->firstOrCreate(['term' => $term]);
        $this->newTerms[$functionId] = '';
        $this->saved('synonym');
    }

    public function removeTerm(int $id): void
    {
        FunctionSynonym::findOrFail($id)->delete();
        $this->saved('synonym');
    }

    public function applyDictionary(): void
    {
        ReapplyDictionary::dispatch();
        $this->dispatch('toast', text: 'The dictionary is being applied to saved CVs. This runs in the background.', type: 'info');
    }

    // Categories

    public function addCategory(): void
    {
        $this->validate(['categoryName' => 'required|string|max:100|unique:categories,name'], attributes: ['categoryName' => 'name']);
        $slug = Str::slug(str_replace('&', 'and', $this->categoryName)) ?: 'category';
        Category::create(['name' => $this->categoryName, 'slug' => Category::where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug]);
        $this->categoryName = '';
        $this->saved('category');
    }

    public function renameCategory(int $id, string $name): void
    {
        $category = Category::findOrFail($id);
        $name = Str::squish(mb_substr($name, 0, 100));
        if ($name === '' || Category::where('name', $name)->whereKeyNot($id)->exists()) {
            $this->dispatch('toast', text: 'That name is empty or already used.', type: 'error');

            return;
        }
        $category->update(['name' => $name]);
        $this->saved('category');
    }

    public function deleteCategory(int $id): void
    {
        Category::findOrFail($id)->delete();
        $this->saved('category');
    }

    // Simple values

    public function saveWeights(): void
    {
        $this->validate(collect(config('cv.defaults.weights'))->mapWithKeys(fn ($v, $k) => ["weights.$k" => 'required|integer|min:0|max:100'])->all());
        if (array_sum($this->weights) < 1) {
            $this->addError('weights.functions', 'At least one weight must be more than 0.');

            return;
        }
        Setting::write('weights', array_map('intval', array_intersect_key($this->weights, config('cv.defaults.weights'))));
        $this->saved('score weights');
    }

    public function saveLimits(): void
    {
        $this->validate(['limits.max_cv_mb' => 'required|integer|min:1|max:100', 'limits.max_files' => 'required|integer|min:1|max:1000', 'limits.max_zip_mb' => 'required|integer|min:1|max:5000', 'limits.max_zip_files' => 'required|integer|min:1|max:20000', 'limits.max_extracted_mb' => 'required|integer|min:1|max:20000']);
        Setting::write('limits', array_map('intval', array_intersect_key($this->limits, config('cv.defaults.limits'))));
        $this->saved('upload limits');
    }

    public function saveAi(): void
    {
        $this->validate(['aiModel' => ['nullable', Rule::in(array_keys(config('cv.ai.models')))]]);
        Setting::write('ai_enabled', $this->aiEnabled);
        Setting::write('ai_model', $this->aiModel);
        Cache::forget('ai.down');
        $this->saved('AI');
    }

    /** The key form changed something, so show the new status and switch. */
    #[On('ai-changed')]
    public function aiChanged(): void
    {
        $this->aiEnabled = (bool) Setting::read('ai_enabled');
    }

    public function reanalyseBasic(): void
    {
        ReanalyseBasicCvs::dispatch();
        $this->dispatch('toast', text: 'CVs that were read in Basic mode are being read again with AI.', type: 'info');
    }

    public function saveRetention(): void
    {
        $this->validate(['retention' => 'required|integer|min:0|max:120']);
        Setting::write('retention_months', (int) $this->retention);
        $this->saved('data retention');
    }

    public function render()
    {
        return view('livewire.settings', [
            'users' => $this->tab === 'users' ? User::with('roles')->orderBy('name')->get() : collect(),
            'functions' => $this->tab === 'functions' ? JobFunction::with(['synonyms' => fn ($q) => $q->orderBy('term')])->orderBy('id')->get() : collect(),
            'categories' => $this->tab === 'categories' ? Category::withCount('candidates')->orderBy('name')->get() : collect(),
            'usage' => $this->tab === 'ai' ? AiUsage::where('created_at', '>=', now()->subMonths(12)->startOfMonth())->groupBy('month', 'model')->orderByDesc('month')
                ->get([DB::raw("date_format(created_at, '%Y-%m') as month"), 'model', DB::raw('count(*) as calls'), DB::raw('sum(input_tokens) as input'), DB::raw('sum(output_tokens) as output')]) : collect(),
            'aiReason' => app(AiGateway::class)->basicModeReason(),
            'basicCount' => $this->tab === 'ai' ? CvFile::where('analysis_mode', 'basic')->count() : 0,
            'logs' => $this->tab === 'activity' ? ActivityLog::with('user')->latest('id')->paginate(50) : null,
        ])->title('Settings');
    }
}
