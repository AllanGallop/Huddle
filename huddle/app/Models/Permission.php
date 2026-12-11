<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    public const PROJECTS_EDIT_ANY = 'projects.edit_any';

    public const PROJECTS_DELETE_ANY = 'projects.delete_any';

    public const EVENTS_EDIT_ANY = 'events.edit_any';

    public const EVENTS_DELETE_ANY = 'events.delete_any';

    public const WIKI_EDIT = 'wiki.edit';

    public const FORMS_MANAGE = 'forms.manage';

    public const ACCREDITATIONS_ASSIGN_VIA_EXAM = 'accreditations.assign_via_exam';

    public const MEMBERS_MANAGE = 'members.manage';

    public const MEMBERS_IMPORT = 'members.import';

    public const MEMBERS_PAYMENTS = 'members.payments';

    public const MEMBERS_ELIGIBILITY = 'members.eligibility';

    public const MEMBERS_LINK = 'members.link';

    public const MEMBERS_EXPORT = 'members.export';

    public const GDPR_MANAGE = 'gdpr.manage';

    public const GDPR_RETENTION = 'gdpr.retention';

    public const REPORTS_FINANCIAL = 'reports.financial';

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return [
            self::PROJECTS_EDIT_ANY,
            self::PROJECTS_DELETE_ANY,
            self::EVENTS_EDIT_ANY,
            self::EVENTS_DELETE_ANY,
            self::WIKI_EDIT,
            self::FORMS_MANAGE,
            self::ACCREDITATIONS_ASSIGN_VIA_EXAM,
            self::MEMBERS_MANAGE,
            self::MEMBERS_IMPORT,
            self::MEMBERS_PAYMENTS,
            self::MEMBERS_ELIGIBILITY,
            self::MEMBERS_LINK,
            self::MEMBERS_EXPORT,
            self::GDPR_MANAGE,
            self::GDPR_RETENTION,
            self::REPORTS_FINANCIAL,
        ];
    }

    protected $fillable = [
        'slug',
        'name',
        'description',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permission')
            ->withTimestamps();
    }
}
