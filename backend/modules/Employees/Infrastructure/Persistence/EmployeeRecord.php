<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * hr_employees (01b §6.3). A plain row: *_enc columns hold Laravel encrypter payloads (AES-256-GCM, ADR 028
 * item 1) and are encrypted and decrypted by the application code, never by casts, so a ciphertext can't leak
 * through toArray(). Shared by every Employees use case so the wave 2 agents don't each define one.
 *
 * @property int $id
 * @property string $ulid
 * @property string $employee_no
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $surname
 * @property string|null $suffix
 * @property string $birthdate_enc
 * @property string $sex
 * @property string $civil_status
 * @property int $dependents
 * @property string|null $contact_enc
 * @property string|null $city
 * @property string|null $province
 * @property string|null $zip_code
 * @property string|null $sss_enc
 * @property string|null $sss_bidx
 * @property string|null $tin_enc
 * @property string|null $tin_bidx
 * @property string|null $philhealth_enc
 * @property string|null $pagibig_enc
 * @property int $department_id
 * @property int $position_id
 * @property string $employment_status
 * @property string $date_hired
 * @property string|null $date_separated
 * @property string|null $separation_reason
 * @property string $status
 * @property int $basic_rate_centavos
 * @property int $honorarium_rate_centavos
 * @property int $other_rate_centavos
 * @property int $default_basic_hours_x100
 * @property string $payroll_group
 * @property string|null $bank_name
 * @property string|null $bank_account_enc
 * @property string|null $emergency_enc
 * @property string|null $education_enc
 * @property string|null $photo_key
 * @property string|null $photo_consent_at
 * @property string|null $blocked_at
 * @property string|null $created_by
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property-read DepartmentRecord $department
 * @property-read PositionRecord $position
 */
final class EmployeeRecord extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SEPARATED = 'separated';

    protected $table = 'hr_employees';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** Never serialise ciphertexts, blind indexes or the private photo key. */
    protected $hidden = [
        'birthdate_enc', 'contact_enc', 'sss_enc', 'sss_bidx', 'tin_enc', 'tin_bidx', 'philhealth_enc', 'pagibig_enc',
        'bank_account_enc', 'emergency_enc', 'education_enc', 'photo_key',
    ];

    protected $casts = [
        'dependents' => 'integer',
        'department_id' => 'integer',
        'position_id' => 'integer',
        'basic_rate_centavos' => 'integer',
        'honorarium_rate_centavos' => 'integer',
        'other_rate_centavos' => 'integer',
        'default_basic_hours_x100' => 'integer',
        'version' => 'integer',
    ];

    /** @return BelongsTo<DepartmentRecord, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(DepartmentRecord::class, 'department_id');
    }

    /** @return BelongsTo<PositionRecord, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(PositionRecord::class, 'position_id');
    }
}
