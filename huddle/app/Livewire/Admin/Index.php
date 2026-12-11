<?php

namespace App\Livewire\Admin;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\MembershipRenewal;
use App\Models\MembershipRenewalAssignment;
use App\Models\OrganizationSetting;
use App\Models\Permission;
use App\Models\ProjectCategory;
use App\Models\Role;
use App\Models\User;
use App\Models\UserFlags;
use App\Notifications\UserInvitationNotification;
use App\Services\ApplicationUpdateService;
use App\Services\BrandingService;
use App\Services\Membership\MembershipAssignmentService;
use App\Services\RoleService;
use App\Services\UserCsvInviteService;
use App\Services\UserDataErasureService;
use App\Services\UserInvitationService;
use App\Support\MinorCurrency;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Admin')]
class Index extends Component
{
    use PasswordValidationRules, ProfileValidationRules, WithFileUploads;

    public string $activeTab = 'users';

    public string $activeSection = 'people';

    public bool $showUserModal = false;

    public bool $showCsvInviteModal = false;

    public $csvInviteUpload = null;

    public bool $csvInviteShowPreview = false;

    /** @var list<array<string, mixed>> */
    public array $csvInviteRows = [];

    public ?int $editingUserId = null;

    public string $userModalMode = 'add';

    public string $name = '';

    public string $email = '';

    /** @var array<int> */
    public array $assignedRoleIds = [];

    public string $password = '';

    public string $password_confirmation = '';

    public bool $settingNewPassword = false;

    public string $account_name = '';

    public string $bank_name = '';

    public string $sort_code = '';

    public string $account_number = '';

    public string $iban = '';

    public string $payment_instructions = '';

    public string $contact_email = '';

    public string $contact_phone = '';

    public string $organisation_name = '';

    public string $address = '';

    public string $finance_email = '';

    public $logoUpload = null;

    public $faviconUpload = null;

    public $bannerLightUpload = null;

    public $bannerDarkUpload = null;

    public bool $showTagModal = false;

    public ?int $editingTagId = null;

    public string $tag_name = '';

    public string $tag_description = '';

    public bool $showCategoryModal = false;

    public ?int $editingCategoryId = null;

    public string $category_name = '';

    public string $category_description = '';

    /** @var array<int> */
    public array $assignedFlagIds = [];

    public bool $showRoleModal = false;

    public ?int $editingRoleId = null;

    public string $role_name = '';

    public string $role_description = '';

    /** @var array<int> */
    public array $assignedPermissionIds = [];

    public string $membershipTab = 'periods';

    public bool $showRenewalModal = false;

    public ?int $editingRenewalId = null;

    public string $renewal_name = '';

    public string $renewal_start_date = '';

    public string $renewal_end_date = '';

    public string $renewal_opens_on = '';

    public string $renewal_closes_on = '';

    public string $renewal_fee = '0';

    public string $renewal_currency = '';

    public bool $renewal_payment_required = false;

    public bool $renewal_self_service = false;

    public string $membership_new_fee = '20.00';

    public string $membership_existing_fee = '10.00';

    public int $membership_late_month = 1;

    public int $membership_late_day = 31;

    public bool $showMembershipAssignmentModal = false;

    public ?int $editingMembershipAssignmentId = null;

    public ?int $membership_assignment_user_id = null;

    public ?int $membership_assignment_renewal_id = null;

    public ?string $installedVersion = null;

    public ?string $latestReleaseTag = null;

    public ?string $latestReleaseUrl = null;

    public ?string $latestReleaseZipUrl = null;

    public bool $updateAvailable = false;

    public ?string $updateCheckMessage = null;

    /** @var list<string> */
    public array $updateOutput = [];

    public function mount(ApplicationUpdateService $updates): void
    {
        $this->loadOrganizationSettings();
        $this->installedVersion = $updates->installedVersion();
    }

    public function setSection(string $section): void
    {
        $defaults = [
            'people' => 'users',
            'taxonomy' => 'tags',
            'membership' => 'membership',
            'organisation' => 'details',
        ];

        if (! isset($defaults[$section])) {
            return;
        }

        $this->activeSection = $section;
        $this->activeTab = $defaults[$section];
    }

    public function setTab(string $tab): void
    {
        $sections = [
            'users' => 'people',
            'roles' => 'people',
            'tags' => 'taxonomy',
            'categories' => 'taxonomy',
            'membership' => 'membership',
            'details' => 'organisation',
            'bank' => 'organisation',
            'branding' => 'organisation',
            'updates' => 'organisation',
        ];

        if (! isset($sections[$tab])) {
            return;
        }

        $this->activeTab = $tab;
        $this->activeSection = $sections[$tab];
    }

    public function setMembershipTab(string $tab): void
    {
        if (in_array($tab, ['periods', 'assignments'], true)) {
            $this->membershipTab = $tab;
        }
    }

    #[Computed]
    public function users()
    {
        return User::query()
            ->with([
                'roles',
                'flags',
                'membershipRenewalAssignments.membershipRenewal',
            ])
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function membershipRenewals()
    {
        return MembershipRenewal::query()
            ->withCount('assignments')
            ->orderByDesc('name')
            ->get();
    }

    #[Computed]
    public function membershipAssignments()
    {
        return MembershipRenewalAssignment::query()
            ->with(['user.membershipRenewalAssignments.membershipRenewal', 'membershipRenewal'])
            ->orderByDesc('updated_at')
            ->get();
    }

    #[Computed]
    public function flags()
    {
        return UserFlags::query()
            ->withCount('users')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function projectCategories()
    {
        return ProjectCategory::query()
            ->withCount('projects')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function roles()
    {
        return Role::query()
            ->withCount(['users', 'permissions'])
            ->with('permissions')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function permissions()
    {
        return Permission::query()->orderBy('name')->get();
    }

    public function openCreateUserModal(string $mode = 'add'): void
    {
        $this->resetUserForm();
        $this->userModalMode = $mode === 'invite' ? 'invite' : 'add';
        $memberRoleId = Role::query()->where('name', 'member')->value('id');
        $this->assignedRoleIds = $memberRoleId ? [(int) $memberRoleId] : [];
        $this->showUserModal = true;
    }

    public function openEditUserModal(int $userId): void
    {
        $user = User::query()->with(['roles', 'flags'])->findOrFail($userId);

        $this->editingUserId = $user->id;
        $this->userModalMode = 'edit';
        $this->name = $user->name;
        $this->email = $user->email;
        $this->assignedRoleIds = $user->roles->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->password = '';
        $this->password_confirmation = '';
        $this->settingNewPassword = false;
        $this->assignedFlagIds = $user->flags->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->showUserModal = true;
    }

    public function closeUserModal(): void
    {
        $this->showUserModal = false;
        $this->resetUserForm();
        $this->resetValidation();
    }

    public function saveUser(): void
    {
        if ($this->userModalMode === 'edit') {
            $this->updateUser();

            return;
        }

        if ($this->userModalMode === 'invite') {
            $this->inviteUser();

            return;
        }

        $this->createUser();
    }

    protected function createUser(): void
    {
        $validated = $this->validate([
            ...$this->profileRules(),
            'assignedRoleIds' => ['required', 'array', 'min:1'],
            'assignedRoleIds.*' => ['integer', 'exists:roles,id'],
            'password' => $this->passwordRules(),
        ]);

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);
        $user->save();
        $user->roles()->sync($validated['assignedRoleIds']);

        $this->syncUserFlags($user);

        $this->closeUserModal();
        unset($this->users);
        session()->flash('status', __('User created successfully.'));
    }

    protected function inviteUser(): void
    {
        $validated = $this->validate([
            ...$this->profileRules(),
            'assignedRoleIds' => ['required', 'array', 'min:1'],
            'assignedRoleIds.*' => ['integer', 'exists:roles,id'],
            'assignedFlagIds' => ['array'],
            'assignedFlagIds.*' => ['integer', 'exists:user_flags,id'],
        ]);

        $user = app(UserInvitationService::class)->invite(
            $validated['name'],
            $validated['email'],
            $validated['assignedRoleIds'],
            $validated['assignedFlagIds'] ?? [],
        );

        $this->closeUserModal();
        unset($this->users);
        session()->flash('status', __('Invitation sent. :name can set their password via the email link.', ['name' => $user->name]));
    }

    public function openCsvInviteModal(): void
    {
        $this->resetCsvInviteForm();
        $this->showCsvInviteModal = true;
    }

    public function closeCsvInviteModal(): void
    {
        $this->showCsvInviteModal = false;
        $this->resetCsvInviteForm();
    }

    public function updatedCsvInviteUpload(): void
    {
        $this->parseCsvInviteUpload();
    }

    public function parseCsvInviteUpload(): void
    {
        $this->validate([
            'csvInviteUpload' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ]);

        try {
            $result = app(UserCsvInviteService::class)->parse($this->csvInviteUpload->getRealPath());
        } catch (\InvalidArgumentException $exception) {
            $this->addError('csvInviteUpload', $exception->getMessage());
            $this->csvInviteRows = [];
            $this->csvInviteShowPreview = false;

            return;
        }

        $this->csvInviteRows = $result['rows'];
        $this->csvInviteShowPreview = true;
        $this->resetValidation('csvInviteUpload');
    }

    public function confirmCsvInvite(): void
    {
        $validRows = array_values(array_filter(
            $this->csvInviteRows,
            fn (array $row) => $row['valid'],
        ));

        if ($validRows === []) {
            $this->addError('csvInviteUpload', __('No valid rows to import.'));

            return;
        }

        $result = app(UserCsvInviteService::class)->importValidRows($validRows);

        $skipped = count($this->csvInviteRows) - count($validRows);
        $this->closeCsvInviteModal();
        unset($this->users, $this->membershipAssignments);

        $message = __(':count invitation(s) sent.', ['count' => $result['invited']]);

        if ($skipped > 0) {
            $message .= ' '.__(':count row(s) skipped due to validation errors.', ['count' => $skipped]);
        }

        if ($result['failed'] !== []) {
            $message .= ' '.__(':count row(s) failed during import.', ['count' => count($result['failed'])]);
        }

        session()->flash('status', $message);
    }

    public function resendInvitation(int $userId): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $user = User::query()->findOrFail($userId);

        if ($user->id === Auth::id()) {
            $this->addError('user', __('You cannot send an invitation to your own account.'));

            return;
        }

        $this->sendInvitationEmail($user);

        session()->flash('status', __('Invitation resent to :email. The previous link is no longer valid.', [
            'email' => $user->email,
        ]));
    }

    protected function sendInvitationEmail(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $user->notify(new UserInvitationNotification($token));
    }

    protected function updateUser(): void
    {
        $user = User::query()->findOrFail($this->editingUserId);

        $rules = [
            ...$this->profileRules($user->id),
            'assignedRoleIds' => ['required', 'array', 'min:1'],
            'assignedRoleIds.*' => ['integer', 'exists:roles,id'],
        ];

        if ($this->settingNewPassword) {
            $rules['password'] = $this->passwordRules();
        }

        $validated = $this->validate($rules);

        $adminRoleId = Role::query()->where('name', 'admin')->value('id');
        $wasAdmin = $user->isAdmin();
        $willBeAdmin = $adminRoleId && in_array((int) $adminRoleId, array_map('intval', $validated['assignedRoleIds']), true);

        if ($wasAdmin && ! $willBeAdmin) {
            $adminCount = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->count();
            if ($adminCount <= 1) {
                $this->addError('assignedRoleIds', __('You cannot remove the only admin role assignment.'));

                return;
            }
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);
        $user->save();
        $user->roles()->sync($validated['assignedRoleIds']);

        if ($this->settingNewPassword && ! empty($validated['password'] ?? null)) {
            $user->updatePassword($validated['password']);
        }

        $this->syncUserFlags($user);

        $this->closeUserModal();
        unset($this->users);
        session()->flash('status', __('User updated successfully.'));
    }

    public function openCreateRoleModal(): void
    {
        $this->resetRoleForm();
        $this->showRoleModal = true;
    }

    public function openEditRoleModal(int $roleId): void
    {
        $role = Role::query()->with('permissions')->findOrFail($roleId);

        $this->editingRoleId = $role->id;
        $this->role_name = $role->name;
        $this->role_description = $role->description ?? '';
        $this->assignedPermissionIds = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->showRoleModal = true;
    }

    public function closeRoleModal(): void
    {
        $this->showRoleModal = false;
        $this->resetRoleForm();
        $this->resetValidation();
    }

    public function saveRole(): void
    {
        $validated = $this->validate([
            'role_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->ignore($this->editingRoleId),
            ],
            'role_description' => ['nullable', 'string', 'max:1000'],
            'assignedPermissionIds' => ['array'],
            'assignedPermissionIds.*' => ['integer', 'exists:permissions,id'],
        ]);

        try {
            if ($this->editingRoleId) {
                RoleService::updateRole(
                    $this->editingRoleId,
                    $validated['role_name'],
                    $validated['role_description'] ?? null,
                    $validated['assignedPermissionIds'] ?? [],
                );
                session()->flash('status', __('Role updated successfully.'));
            } else {
                RoleService::createRole(
                    $validated['role_name'],
                    $validated['role_description'] ?? null,
                    $validated['assignedPermissionIds'] ?? [],
                );
                session()->flash('status', __('Role created successfully.'));
            }
        } catch (ValidationException $e) {
            throw $e;
        }

        $this->closeRoleModal();
        unset($this->roles, $this->users);
    }

    public function deleteRole(int $roleId): void
    {
        try {
            RoleService::deleteRole($roleId);
            session()->flash('status', __('Role deleted successfully.'));
        } catch (ValidationException $e) {
            $message = $e->validator->errors()->first() ?: $e->getMessage();
            $this->addError('role', $message);

            return;
        }

        unset($this->roles, $this->users);
    }

    protected function resetRoleForm(): void
    {
        $this->reset([
            'editingRoleId',
            'role_name',
            'role_description',
            'assignedPermissionIds',
        ]);
        $this->assignedPermissionIds = [];
    }

    public function openCreateTagModal(): void
    {
        $this->resetTagForm();
        $this->showTagModal = true;
    }

    public function openEditTagModal(int $tagId): void
    {
        $tag = UserFlags::query()->findOrFail($tagId);

        $this->editingTagId = $tag->id;
        $this->tag_name = $tag->name;
        $this->tag_description = $tag->description ?? '';
        $this->showTagModal = true;
    }

    public function closeTagModal(): void
    {
        $this->showTagModal = false;
        $this->resetTagForm();
        $this->resetValidation();
    }

    public function saveTag(): void
    {
        $validated = $this->validate([
            'tag_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('user_flags', 'name')->ignore($this->editingTagId),
            ],
            'tag_description' => ['nullable', 'string', 'max:500'],
        ]);

        $data = [
            'name' => $validated['tag_name'],
            'description' => $validated['tag_description'] ?? '',
        ];

        if ($this->editingTagId) {
            UserFlags::query()->findOrFail($this->editingTagId)->update($data);
            session()->flash('status', __('Tag updated successfully.'));
        } else {
            UserFlags::create($data);
            session()->flash('status', __('Tag created successfully.'));
        }

        $this->closeTagModal();
        unset($this->flags);
    }

    public function updatedRenewalName(): void
    {
        if (preg_match('/^\d{4}$/', $this->renewal_name) !== 1) {
            return;
        }

        $this->renewal_start_date = "{$this->renewal_name}-01-01";
        $this->renewal_end_date = "{$this->renewal_name}-12-31";
        $this->renewal_opens_on = $this->renewal_start_date;
        $this->renewal_closes_on = $this->renewal_end_date;
    }

    public function openCreateRenewalModal(): void
    {
        $this->resetRenewalForm();
        $this->showRenewalModal = true;
    }

    public function openEditRenewalModal(int $renewalId): void
    {
        $renewal = MembershipRenewal::query()->findOrFail($renewalId);

        $this->editingRenewalId = $renewal->id;
        $this->renewal_name = $renewal->name;
        $this->renewal_start_date = $renewal->start_date->format('Y-m-d');
        $this->renewal_end_date = $renewal->end_date->format('Y-m-d');
        $this->renewal_opens_on = $renewal->opens_on?->format('Y-m-d') ?? '';
        $this->renewal_closes_on = $renewal->closes_on?->format('Y-m-d') ?? '';
        $this->renewal_fee = MinorCurrency::toMajorString((int) $renewal->fee_minor);
        $this->renewal_currency = $renewal->currency;
        $this->renewal_payment_required = (bool) $renewal->payment_required;
        $this->renewal_self_service = (bool) $renewal->self_service_enabled;
        $this->showRenewalModal = true;
    }

    public function closeRenewalModal(): void
    {
        $this->showRenewalModal = false;
        $this->resetRenewalForm();
        $this->resetValidation();
    }

    public function saveRenewal(): void
    {
        $validated = $this->validate([
            'renewal_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('membership_renewals', 'name')->ignore($this->editingRenewalId),
            ],
            'renewal_start_date' => ['required', 'date'],
            'renewal_end_date' => ['required', 'date', 'after_or_equal:renewal_start_date'],
            'renewal_opens_on' => ['nullable', 'date'],
            'renewal_closes_on' => ['nullable', 'date', 'after_or_equal:renewal_opens_on'],
            'renewal_fee' => ['nullable', 'numeric', 'min:0'],
            'renewal_currency' => ['nullable', 'string', 'size:3'],
            'renewal_payment_required' => ['boolean'],
            'renewal_self_service' => ['boolean'],
        ]);

        $data = [
            'name' => $validated['renewal_name'],
            'start_date' => $validated['renewal_start_date'],
            'end_date' => $validated['renewal_end_date'],
            'opens_on' => $validated['renewal_opens_on'] ?: null,
            'closes_on' => $validated['renewal_closes_on'] ?: null,
            'fee_minor' => MinorCurrency::fromMajor((string) ($validated['renewal_fee'] ?? '0')),
            'currency' => strtoupper($validated['renewal_currency'] ?: (string) config('membership.default_currency', 'GBP')),
            'payment_required' => $this->renewal_payment_required,
            'self_service_enabled' => $this->renewal_self_service,
        ];

        if ($this->editingRenewalId) {
            MembershipRenewal::query()->findOrFail($this->editingRenewalId)->update($data);
            session()->flash('status', __('Membership period updated successfully.'));
        } else {
            MembershipRenewal::create($data);
            session()->flash('status', __('Membership period created successfully.'));
        }

        $this->closeRenewalModal();
        unset($this->membershipRenewals, $this->membershipAssignments, $this->users);
    }

    public function deleteRenewal(int $renewalId): void
    {
        $renewal = MembershipRenewal::query()->findOrFail($renewalId);
        $renewal->assignments()->delete();
        $renewal->delete();

        unset($this->membershipRenewals, $this->membershipAssignments, $this->users);
        session()->flash('status', __('Membership period deleted successfully.'));
    }

    public function openCreateMembershipAssignmentModal(): void
    {
        $this->resetMembershipAssignmentForm();
        $this->showMembershipAssignmentModal = true;
    }

    public function openEditMembershipAssignmentModal(int $assignmentId): void
    {
        $assignment = MembershipRenewalAssignment::query()->findOrFail($assignmentId);

        $this->editingMembershipAssignmentId = $assignment->id;
        $this->membership_assignment_user_id = $assignment->user_id;
        $this->membership_assignment_renewal_id = $assignment->membership_renewal_id;
        $this->showMembershipAssignmentModal = true;
    }

    public function closeMembershipAssignmentModal(): void
    {
        $this->showMembershipAssignmentModal = false;
        $this->resetMembershipAssignmentForm();
        $this->resetValidation();
    }

    public function saveMembershipAssignment(MembershipAssignmentService $assignments): void
    {
        $validated = $this->validate([
            'membership_assignment_user_id' => [
                'required',
                'exists:users,id',
            ],
            'membership_assignment_renewal_id' => ['required', 'exists:membership_renewals,id'],
        ]);

        $user = User::query()->findOrFail($validated['membership_assignment_user_id']);
        $period = MembershipRenewal::query()->findOrFail($validated['membership_assignment_renewal_id']);

        if ($this->editingMembershipAssignmentId) {
            $existing = MembershipRenewalAssignment::query()->findOrFail($this->editingMembershipAssignmentId);
            if ((int) $existing->membership_renewal_id !== (int) $period->id || (int) $existing->user_id !== (int) $user->id) {
                $existing->delete();
                $assignments->assignToUser($user, $period);
            }
            session()->flash('status', __('Membership assignment updated successfully.'));
        } else {
            $assignments->assignToUser($user, $period);
            session()->flash('status', __('Membership assigned successfully.'));
        }

        $this->closeMembershipAssignmentModal();
        unset($this->membershipAssignments, $this->membershipRenewals, $this->users);
    }

    public function deleteMembershipAssignment(int $assignmentId): void
    {
        MembershipRenewalAssignment::query()->findOrFail($assignmentId)->delete();

        unset($this->membershipAssignments, $this->membershipRenewals, $this->users);
        session()->flash('status', __('Membership assignment removed successfully.'));
    }

    protected function resetRenewalForm(): void
    {
        $this->reset([
            'editingRenewalId',
            'renewal_name',
            'renewal_start_date',
            'renewal_end_date',
            'renewal_opens_on',
            'renewal_closes_on',
            'renewal_fee',
            'renewal_currency',
            'renewal_payment_required',
            'renewal_self_service',
        ]);
    }

    protected function resetMembershipAssignmentForm(): void
    {
        $this->reset([
            'editingMembershipAssignmentId',
            'membership_assignment_user_id',
            'membership_assignment_renewal_id',
        ]);
    }

    public function deleteTag(int $tagId): void
    {
        $tag = UserFlags::query()->findOrFail($tagId);
        $tag->users()->detach();
        $tag->delete();

        unset($this->flags, $this->users);
        session()->flash('status', __('Tag deleted successfully.'));
    }

    public function openCreateCategoryModal(): void
    {
        $this->resetCategoryForm();
        $this->showCategoryModal = true;
    }

    public function openEditCategoryModal(int $categoryId): void
    {
        $category = ProjectCategory::query()->findOrFail($categoryId);

        $this->editingCategoryId = $category->id;
        $this->category_name = $category->name;
        $this->category_description = $category->description ?? '';
        $this->showCategoryModal = true;
    }

    public function closeCategoryModal(): void
    {
        $this->showCategoryModal = false;
        $this->resetCategoryForm();
        $this->resetValidation();
    }

    public function saveCategory(): void
    {
        $validated = $this->validate([
            'category_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('project_categories', 'name')->ignore($this->editingCategoryId),
            ],
            'category_description' => ['nullable', 'string', 'max:500'],
        ]);

        $data = [
            'name' => $validated['category_name'],
            'description' => $validated['category_description'] ?? '',
        ];

        if ($this->editingCategoryId) {
            ProjectCategory::query()->findOrFail($this->editingCategoryId)->update($data);
            session()->flash('status', __('Category updated successfully.'));
        } else {
            ProjectCategory::create($data);
            session()->flash('status', __('Category created successfully.'));
        }

        $this->closeCategoryModal();
        unset($this->projectCategories);
    }

    public function deleteCategory(int $categoryId): void
    {
        $category = ProjectCategory::query()->findOrFail($categoryId);
        $category->projects()->detach();
        $category->delete();

        unset($this->projectCategories);
        session()->flash('status', __('Category deleted successfully.'));
    }

    protected function resetCategoryForm(): void
    {
        $this->reset(['editingCategoryId', 'category_name', 'category_description']);
    }

    protected function syncUserFlags(User $user): void
    {
        $this->validate([
            'assignedFlagIds' => ['array'],
            'assignedFlagIds.*' => ['integer', 'exists:user_flags,id'],
        ]);

        $user->flags()->sync($this->assignedFlagIds);
    }

    protected function resetTagForm(): void
    {
        $this->reset(['editingTagId', 'tag_name', 'tag_description']);
    }

    public function deleteUser(int $userId): void
    {
        $user = User::query()->findOrFail($userId);

        if ($user->id === Auth::id()) {
            $this->addError('user', __('You cannot delete your own account.'));

            return;
        }

        if ($user->isAdmin() && User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->count() <= 1) {
            $this->addError('user', __('You cannot remove the only admin account.'));

            return;
        }

        $erasure = app(UserDataErasureService::class);

        if ($erasure->isPlaceholder($user)) {
            $this->addError('user', __('This system account cannot be deleted.'));

            return;
        }

        $erasure->erase($user);

        unset($this->users);
        session()->flash('status', __('User deleted successfully.'));
    }

    public function saveOrganisationDetails(): void
    {
        $validated = $this->validate([
            'organisation_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'contact_email' => $this->optionalEmailRule($this->contact_email),
            'finance_email' => $this->optionalEmailRule($this->finance_email),
        ]);

        $validated['organisation_name'] = $validated['organisation_name'] ?: null;
        $validated['address'] = $validated['address'] ?: null;
        $validated['contact_phone'] = $validated['contact_phone'] ?: null;
        $validated['contact_email'] = $validated['contact_email'] ?: null;
        $validated['finance_email'] = $validated['finance_email'] ?: null;

        OrganizationSetting::instance()->update($validated);

        session()->flash('status', __('Organisation details saved.'));
    }

    public function saveBankDetails(): void
    {
        $validated = $this->validate([
            'account_name' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'sort_code' => ['nullable', 'string', 'max:32'],
            'account_number' => ['nullable', 'string', 'max:32'],
            'iban' => ['nullable', 'string', 'max:64'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        OrganizationSetting::instance()->update($validated);

        session()->flash('status', __('Bank details saved.'));
    }

    public function saveBranding(BrandingService $branding): void
    {
        $this->validate([
            'logoUpload' => ['nullable', 'file', 'mimes:svg,png,jpg,jpeg,webp', 'max:2048'],
            'faviconUpload' => ['nullable', 'file', 'mimes:svg,png,ico', 'max:512'],
            'bannerLightUpload' => ['nullable', 'file', 'mimes:svg,png,jpg,jpeg,webp', 'max:2048'],
            'bannerDarkUpload' => ['nullable', 'file', 'mimes:svg,png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $settings = OrganizationSetting::instance();

        if ($this->logoUpload) {
            $branding->storeUpload($settings, $this->logoUpload, 'logo');
        }

        if ($this->faviconUpload) {
            $branding->storeUpload($settings, $this->faviconUpload, 'favicon');
        }

        if ($this->bannerLightUpload) {
            $branding->storeUpload($settings, $this->bannerLightUpload, 'banner_light');
        }

        if ($this->bannerDarkUpload) {
            $branding->storeUpload($settings, $this->bannerDarkUpload, 'banner_dark');
        }

        $this->reset(['logoUpload', 'faviconUpload', 'bannerLightUpload', 'bannerDarkUpload']);
        $settings->refresh();

        session()->flash('status', __('Branding saved.'));
    }

    public function resetBranding(BrandingService $branding): void
    {
        $branding->resetBranding(OrganizationSetting::instance());

        $this->reset(['logoUpload', 'faviconUpload', 'bannerLightUpload', 'bannerDarkUpload']);

        session()->flash('status', __('Branding reset to defaults.'));
    }

    public function checkForUpdates(ApplicationUpdateService $updates): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $result = $updates->checkLatestRelease();

        $this->installedVersion = $updates->installedVersion();
        $this->latestReleaseTag = $result['tag'];
        $this->latestReleaseUrl = $result['html_url'];
        $this->latestReleaseZipUrl = $result['zip_url'];
        $this->updateAvailable = $result['update_available'];
        $this->updateCheckMessage = $result['message'];

        if ($result['ok'] && $result['update_available']) {
            session()->flash('status', __('A newer release (:tag) is available.', [
                'tag' => $result['tag'],
            ]));
        } elseif ($result['ok']) {
            session()->flash('status', __('You are on the latest release.'));
        }
    }

    public function applyDatabaseUpdate(ApplicationUpdateService $updates): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $result = $updates->applyDatabaseUpdates();
        $this->updateOutput = $result['output'];
        $this->installedVersion = $updates->installedVersion();

        if ($result['ok']) {
            session()->flash('status', $result['message']);
        } else {
            $this->addError('update', $result['message']);
        }
    }

    #[Computed]
    public function organizationSettings(): OrganizationSetting
    {
        return OrganizationSetting::instance();
    }

    protected function loadOrganizationSettings(): void
    {
        $settings = OrganizationSetting::instance();

        $this->account_name = $settings->account_name ?? '';
        $this->bank_name = $settings->bank_name ?? '';
        $this->sort_code = $settings->sort_code ?? '';
        $this->account_number = $settings->account_number ?? '';
        $this->iban = $settings->iban ?? '';
        $this->payment_instructions = $settings->payment_instructions ?? '';
        $this->contact_email = $settings->contact_email ?? '';
        $this->contact_phone = $settings->contact_phone ?? '';
        $this->organisation_name = $settings->organisation_name ?? '';
        $this->address = $settings->address ?? '';
        $this->finance_email = $settings->finance_email ?? '';
        $this->membership_new_fee = MinorCurrency::toMajorString((int) $settings->membership_new_fee_minor);
        $this->membership_existing_fee = MinorCurrency::toMajorString((int) $settings->membership_existing_fee_minor);
        $this->membership_late_month = (int) $settings->membership_late_renewal_month;
        $this->membership_late_day = (int) $settings->membership_late_renewal_day;
    }

    public function saveMembershipRates(): void
    {
        $validated = $this->validate([
            'membership_new_fee' => ['required', 'numeric', 'min:0'],
            'membership_existing_fee' => ['required', 'numeric', 'min:0'],
            'membership_late_month' => ['required', 'integer', 'between:1,12'],
            'membership_late_day' => ['required', 'integer', 'between:1,31'],
        ]);

        if (! checkdate((int) $validated['membership_late_month'], (int) $validated['membership_late_day'], 2023)) {
            $this->addError('membership_late_day', __('Choose a date that exists in every year.'));

            return;
        }

        OrganizationSetting::instance()->update([
            'membership_new_fee_minor' => MinorCurrency::fromMajor((string) $validated['membership_new_fee']),
            'membership_existing_fee_minor' => MinorCurrency::fromMajor((string) $validated['membership_existing_fee']),
            'membership_late_renewal_month' => (int) $validated['membership_late_month'],
            'membership_late_renewal_day' => (int) $validated['membership_late_day'],
        ]);

        session()->flash('status', __('Membership rates saved.'));
    }

    /**
     * @return list<string>
     */
    protected function optionalEmailRule(string $value): array
    {
        return $value === ''
            ? ['nullable', 'string', 'max:255']
            : ['required', 'email', 'max:255'];
    }

    protected function resetUserForm(): void
    {
        $this->reset([
            'editingUserId',
            'name',
            'email',
            'assignedRoleIds',
            'password',
            'password_confirmation',
            'settingNewPassword',
            'assignedFlagIds',
        ]);
        $this->assignedRoleIds = [];
        $this->assignedFlagIds = [];
        $this->settingNewPassword = false;
        $this->userModalMode = 'add';
    }

    protected function resetCsvInviteForm(): void
    {
        $this->reset([
            'csvInviteUpload',
            'csvInviteRows',
            'csvInviteShowPreview',
        ]);
        $this->csvInviteRows = [];
        $this->csvInviteShowPreview = false;
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.index');
    }
}
