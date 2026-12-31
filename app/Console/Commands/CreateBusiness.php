<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\User;
use App\Models\WorkingHour;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

use function Laravel\Prompts\text;

/**
 * Onboards a business in one step: the business, its manager's account and
 * a default week of working hours. Businesses cannot sign up by themselves
 * yet, so this is how the operator adds one.
 */
class CreateBusiness extends Command
{
    protected $signature = 'nobat:business:create
        {name? : Business name, as customers will see it}
        {--slug= : Booking address /b/<slug>: lowercase Latin letters, digits and hyphens}
        {--phone= : Iranian landline or mobile number of the business}
        {--category= : medical, beauty, sport, education, services or other}
        {--address= : Address shown on the booking page}
        {--description= : Short description shown on the booking page}
        {--owner-name= : Name of the manager}
        {--owner-email= : Sign-in e-mail of the manager; an existing account without a business is reused}
        {--without-hours : Skip the default working hours}
        {--inactive : Keep the business hidden until a super admin activates it}';

    protected $description = 'Create a business with its manager account and default working hours';

    /**
     * Saturday to Wednesday 09:00-17:00 and Thursday 09:00-13:00, the most
     * common Iranian week; the manager adjusts them under Working hours.
     *
     * @var list<array{int, string, string}>
     */
    private const DEFAULT_HOURS = [
        [WorkingHour::SATURDAY, '09:00', '17:00'],
        [WorkingHour::SUNDAY, '09:00', '17:00'],
        [WorkingHour::MONDAY, '09:00', '17:00'],
        [WorkingHour::TUESDAY, '09:00', '17:00'],
        [WorkingHour::WEDNESDAY, '09:00', '17:00'],
        [WorkingHour::THURSDAY, '09:00', '13:00'],
    ];

    public function handle(): int
    {
        // Prompts, validation messages and the report all speak English.
        $locale = app()->getLocale();
        app()->setLocale('en');

        try {
            return $this->onboard();
        } finally {
            app()->setLocale($locale);
        }
    }

    private function onboard(): int
    {
        $input = $this->collectInput();

        $validator = Validator::make($input, $this->rules(), [], [
            'slug' => 'booking address',
            'owner_name' => 'manager name',
            'owner_email' => 'manager e-mail',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $owner = User::query()->where('email', $input['owner_email'])->first();

        // The panel works on a manager's first business only, so a second one
        // on the same account could never be managed.
        if ($owner !== null && $owner->ownedBusinesses()->exists()) {
            $this->components->error("{$owner->email} already manages a business. Use another e-mail for this one.");

            return self::FAILURE;
        }

        $password = $owner === null ? Str::password(16, symbols: false) : null;
        $withHours = ! (bool) $this->option('without-hours');

        /** @var Business $business */
        $business = DB::transaction(function () use ($input, $owner, $password, $withHours): Business {
            $owner ??= User::query()->create([
                'name' => $input['owner_name'],
                'email' => $input['owner_email'],
                'password' => $password,
            ]);

            $owner->assignRole(Role::findOrCreate(User::ROLE_MANAGER, 'web'));

            $business = $owner->ownedBusinesses()->create([
                'name' => $input['name'],
                'slug' => $input['slug'],
                'phone' => $input['phone'],
                'category' => $input['category'],
                'address' => $input['address'],
                'description' => $input['description'],
                'is_active' => ! (bool) $this->option('inactive'),
            ]);

            if ($withHours) {
                foreach (self::DEFAULT_HOURS as [$weekday, $startsAt, $endsAt]) {
                    $business->workingHours()->create([
                        'staff_id' => null,
                        'weekday' => $weekday,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                    ]);
                }
            }

            return $business;
        });

        $this->report($business, $password, $withHours);

        return self::SUCCESS;
    }

    /**
     * Arguments and options first; whatever is missing is asked for when the
     * console is interactive and left empty for validation otherwise.
     *
     * @return array{name: string, slug: string, phone: string, category: ?string, address: ?string, description: ?string, owner_name: string, owner_email: string}
     */
    private function collectInput(): array
    {
        $argument = $this->argument('name');
        $name = $this->orAsk(is_string($argument) && trim($argument) !== '' ? trim($argument) : null, 'Business name');
        $slug = $this->orAsk(
            $this->filled('slug'),
            'Booking address /b/...',
            default: Str::slug($name),
            hint: 'Lowercase Latin letters, digits and hyphens',
        );
        $phone = $this->orAsk($this->filled('phone'), 'Business phone', hint: 'Iranian landline or mobile, such as 02188776655');
        $ownerName = $this->orAsk($this->filled('owner-name'), 'Manager name');
        $ownerEmail = $this->orAsk($this->filled('owner-email'), 'Manager e-mail', hint: 'An existing account without a business is reused');

        return [
            'name' => $name,
            'slug' => Str::lower($slug),
            'phone' => Phone::normalize($phone) !== '' ? Phone::normalize($phone) : $phone,
            'category' => $this->filled('category'),
            'address' => $this->filled('address'),
            'description' => $this->filled('description'),
            'owner_name' => $ownerName,
            'owner_email' => Str::lower($ownerEmail),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return Business::detailRules() + [
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique(Business::class, 'slug')],
            'category' => ['nullable', Rule::in(Business::CATEGORIES)],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * The trimmed value of an option, or null when it was not given.
     */
    private function filled(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function orAsk(?string $value, string $label, string $default = '', string $hint = ''): string
    {
        if ($value !== null || ! $this->input->isInteractive()) {
            return $value ?? '';
        }

        return trim(text(label: $label, default: $default, required: true, hint: $hint));
    }

    private function report(Business $business, ?string $password, bool $withHours): void
    {
        $owner = $business->owner()->firstOrFail();

        $this->components->info("{$business->name} is ready.");

        $this->components->twoColumnDetail('Booking page', route('businesses.show', $business->slug));
        $this->components->twoColumnDetail('Directory', $business->is_active ? 'listed' : 'hidden until a super admin activates it');
        $this->components->twoColumnDetail('Working hours', $withHours ? 'Saturday to Wednesday 09:00-17:00, Thursday 09:00-13:00' : 'none yet');
        $this->components->twoColumnDetail('Sign-in page', route('login'));
        $this->components->twoColumnDetail('Manager', "{$owner->name} <{$owner->email}>");
        $this->components->twoColumnDetail('Password', $password ?? 'unchanged, the account already existed');

        if ($password !== null) {
            $this->newLine();
            $this->components->warn('The password is shown only once: share it privately and ask the manager to change it in Settings.');
        }

        $this->components->bulletList([
            'The manager adds services and staff in the panel, then shares the booking page.',
            'docs/OWNER-GUIDE.md walks them through the panel.',
        ]);
    }
}
