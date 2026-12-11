<?php

namespace App\Livewire\Settings;

use App\Concerns\ProfileValidationRules;
use App\Services\Membership\MemberRegistrar;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Profile extends Component
{
    use ProfileValidationRules;
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $telephone = '';

    public string $date_of_birth = '';

    public string $address_line_1 = '';

    public string $address_line_2 = '';

    public string $locality = '';

    public string $region = '';

    public string $postal_code = '';

    public string $country = '';

    public string $emergency_contact_name = '';

    public string $emergency_contact_relationship = '';

    public string $emergency_contact_telephone = '';

    public $photo = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->email = $user->email;
        $member = $user->member;

        if ($member === null) {
            return;
        }

        $this->telephone = (string) $member->telephone;
        $this->date_of_birth = $member->date_of_birth?->format('Y-m-d') ?? '';
        $this->address_line_1 = (string) $member->address_line_1;
        $this->address_line_2 = (string) $member->address_line_2;
        $this->locality = (string) $member->locality;
        $this->region = (string) $member->region;
        $this->postal_code = (string) $member->postal_code;
        $this->country = (string) $member->country;
        $this->emergency_contact_name = (string) $member->emergency_contact_name;
        $this->emergency_contact_relationship = (string) $member->emergency_contact_relationship;
        $this->emergency_contact_telephone = (string) $member->emergency_contact_telephone;
    }

    public function updateMemberDetails(MemberRegistrar $registrar): void
    {
        $member = Auth::user()->member;
        abort_unless($member !== null, 404);

        $validated = $this->validate([
            'telephone' => ['nullable', 'string', 'max:50'],
            'date_of_birth' => ['nullable', 'date'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'country' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:255'],
            'emergency_contact_telephone' => ['nullable', 'string', 'max:50'],
        ]);

        $registrar->updateContact($member, $validated, Auth::user(), true);
        $this->dispatch('profile-updated', name: Auth::user()->name);
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
    }

    public function updatedPhoto(): void
    {
        $this->uploadPhoto();
    }

    public function uploadPhoto(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'max:2048'],
        ]);

        /** @var TemporaryUploadedFile $photo */
        $photo = $this->photo;
        $user = Auth::user();

        $user->deleteAvatarFile();

        $path = $photo->store('avatars/'.$user->id, 'public');

        $user->forceFill(['avatar_path' => $path])->save();

        $this->reset('photo');
        $this->dispatch('profile-updated', name: $user->name);
    }

    public function removePhoto(): void
    {
        $user = Auth::user();

        $user->deleteAvatarFile();
        $user->forceFill(['avatar_path' => null])->save();

        $this->reset('photo');
        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }

    #[Computed]
    public function membership()
    {
        return Auth::user()->load([
            'roles',
            'flags',
            'member.assignments.membershipRenewal',
            'member.renewals.payments',
            'membershipRenewalAssignments' => fn ($query) => $query
                ->with('membershipRenewal')
                ->orderByDesc('membership_renewal_id'),
            'accreditationAssignments' => fn ($query) => $query
                ->with('accreditation')
                ->orderBy('accreditation_id'),
        ]);
    }
}
