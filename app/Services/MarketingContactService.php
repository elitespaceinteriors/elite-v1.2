<?php

namespace App\Services;

use App\Models\MarketingContact;
use App\Models\MarketingList;
use App\Models\MarketingSuppression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class MarketingContactService
{
    public function __construct(private readonly AuditLogger $audit, private readonly SettingsService $settings) {}

    /** Digits with the country code, or null when it cannot be a phone number. */
    public function phone(?string $value): ?string
    {
        $value = trim((string) $value);
        $digits = (string) preg_replace('/\D+/', '', $value);
        if (preg_match('/[a-z]/i', $value) || str_contains($value, '.')) {
            return null; // Spreadsheet values such as 9.19E+11 have already lost digits.
        }
        $international = str_starts_with($value, '+') || str_starts_with($digits, '00');
        $digits = ltrim($digits, '0');
        if (! $international && strlen($digits) === 10) {
            $digits = $this->settings->get('marketing.country_code').$digits;
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }

    public function email(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));

        return strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }

    /** @param list<string> $headers */
    public static function guessColumn(array $headers, string $pattern): string
    {
        foreach ($headers as $header) {
            if (preg_match($pattern, $header)) {
                return $header;
            }
        }

        return '';
    }

    /**
     * @param array{headers:list<string>,rows:list<list<?string>>,row_numbers:list<int>} $file
     * @return array{added:int,rejected:int}
     */
    public function import(MarketingList $list, array $file, string $phoneColumn, string $emailColumn): array
    {
        Gate::authorize('marketing.contacts.manage');
        $headers = $file['headers'];
        $phoneColumn = $list->serves('whatsapp') && in_array($phoneColumn, $headers, true) ? $phoneColumn : null;
        $emailColumn = $list->serves('email') && in_array($emailColumn, $headers, true) ? $emailColumn : null;
        if ($phoneColumn === null && $emailColumn === null) {
            throw ValidationException::withMessages(['phoneColumn' => 'Choose the column that holds the phone number or email address.']);
        }

        return DB::transaction(function () use ($list, $file, $headers, $phoneColumn, $emailColumn): array {
            $list = MarketingList::query()->lockForUpdate()->findOrFail($list->id);
            $phones = $list->contacts()->whereNotNull('phone')->pluck('phone')->flip()->all();
            $emails = $list->contacts()->whereNotNull('email')->pluck('email')->flip()->all();
            $now = now();
            $new = [];
            $errors = [];
            foreach ($file['rows'] as $index => $cells) {
                $fields = [];
                foreach ($headers as $column => $header) {
                    $fields[$header] = (string) ($cells[$column] ?? '');
                }
                $phoneText = $phoneColumn === null ? '' : $fields[$phoneColumn];
                $emailText = $emailColumn === null ? '' : $fields[$emailColumn];
                $phone = $this->phone($phoneText);
                $email = $this->email($emailText);
                $problem = match (true) {
                    $phoneText !== '' && $phone === null => 'Phone number is not valid: '.$phoneText,
                    $emailText !== '' && $email === null => 'Email address is not valid: '.$emailText,
                    $phone === null && $email === null => 'No phone number or email address.',
                    $phone !== null && isset($phones[$phone]) => 'Phone number is already in the list: '.$phone,
                    $email !== null && isset($emails[$email]) => 'Email address is already in the list: '.$email,
                    default => null,
                };
                if ($problem !== null) {
                    $errors[] = ['row' => $file['row_numbers'][$index], 'problem' => mb_substr($problem, 0, 200)];

                    continue;
                }
                if ($phone !== null) $phones[$phone] = true;
                if ($email !== null) $emails[$email] = true;
                $new[] = ['marketing_list_id' => $list->id, 'phone' => $phone, 'email' => $email, 'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_chunk($new, 500) as $chunk) {
                MarketingContact::query()->insert($chunk);
            }
            $list->update([
                'columns' => array_values(array_unique([...($list->columns ?? []), ...$headers])),
                'phone_column' => $list->phone_column ?? $phoneColumn, 'email_column' => $list->email_column ?? $emailColumn, 'import_errors' => $errors,
            ]);
            $this->audit->record('marketing.contacts_imported', $list, [], ['added' => count($new), 'rejected' => count($errors)]);

            return ['added' => count($new), 'rejected' => count($errors)];
        });
    }

    /** @param array<string, string> $fields */
    public function save(MarketingList $list, ?int $contactId, string $phone, string $email, array $fields): void
    {
        Gate::authorize('marketing.contacts.manage');
        $contact = $contactId ? $list->contacts()->findOrFail($contactId) : new MarketingContact(['marketing_list_id' => $list->id]);
        $cleanPhone = $this->phone($phone);
        $cleanEmail = $this->email($email);
        $errors = [];
        if (trim($phone) !== '' && $cleanPhone === null) $errors['phone'] = 'Enter a valid phone number with its country code.';
        if (trim($email) !== '' && $cleanEmail === null) $errors['email'] = 'Enter a valid email address.';
        if ($errors === [] && ! (($list->serves('whatsapp') && $cleanPhone) || ($list->serves('email') && $cleanEmail))) {
            $errors[$list->serves('whatsapp') ? 'phone' : 'email'] = 'Enter '.($list->channel === 'combined' ? 'a phone number or email address.' : ($list->channel === 'email' ? 'an email address.' : 'a phone number.'));
        }
        foreach (['phone' => $cleanPhone, 'email' => $cleanEmail] as $key => $value) {
            if ($value !== null && $list->contacts()->where($key, $value)->whereKeyNot($contact->id ?? 0)->exists()) {
                $errors[$key] = 'This is already in the list.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $values = [];
        foreach ($list->columns ?? [] as $column) {
            $values[$column] = mb_substr(trim((string) ($fields[$column] ?? '')), 0, 2000);
        }
        if ($list->phone_column) $values[$list->phone_column] = (string) $cleanPhone;
        if ($list->email_column) $values[$list->email_column] = (string) $cleanEmail;
        $contact->fill(['phone' => $cleanPhone, 'email' => $cleanEmail, 'fields' => $values])->save();
        $this->audit->record($contactId ? 'marketing.contact_updated' : 'marketing.contact_added', $contact);
    }

    public function suppress(string $channel, string $address, string $reason): void
    {
        $row = MarketingSuppression::query()->firstOrCreate(['channel' => $channel, 'address' => $address], ['reason' => $reason, 'created_by' => auth()->id()]);
        if ($row->wasRecentlyCreated) {
            $this->audit->record('marketing.opted_out', $row, [], ['channel' => $channel, 'reason' => $reason]);
        }
    }
}
