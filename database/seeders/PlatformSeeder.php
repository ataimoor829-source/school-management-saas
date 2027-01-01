<?php

namespace Database\Seeders;

use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Platform-level data: the super admin and default bilingual WhatsApp templates
 * (school_id NULL = shared by every school until a school overrides them).
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['school_id' => null, 'email' => 'admin@schoolops.test'],
            ['name' => 'Platform Admin', 'role' => UserRole::SuperAdmin, 'password' => 'password', 'is_active' => true],
        );

        foreach ($this->templates() as [$type, $locale, $name, $body]) {
            MessageTemplate::query()->updateOrCreate(
                ['school_id' => null, 'type' => $type, 'locale' => $locale, 'name' => $name],
                ['body' => $body, 'is_active' => true],
            );
        }
    }

    /** Placeholders: {school_name} {father_name} {student_names} {amount} {due_date} {month} {challan_no} {receipt_no} {balance} {student_name} {class} {date} */
    private function templates(): array
    {
        return [
            [MessageType::FeeReminder, 'en', 'Monthly fee reminder',
                "Assalam-o-Alaikum {father_name},\nThis is a reminder from {school_name}. The fee for {month} for {student_names} is {amount}, due by {due_date} (Challan {challan_no}).\nPlease ignore if already paid. JazakAllah."],
            [MessageType::FeeReminder, 'ur', 'ماہانہ فیس یاد دہانی',
                "السلام علیکم {father_name}،\n{school_name} کی جانب سے یاد دہانی: {student_names} کی {month} کی فیس {amount} ہے جو {due_date} تک جمع کروانی ہے (چالان نمبر {challan_no})۔\nاگر فیس جمع ہو چکی ہے تو اس پیغام کو نظر انداز کریں۔ جزاک اللہ۔"],
            [MessageType::PaymentReceipt, 'en', 'Payment receipt',
                "Assalam-o-Alaikum {father_name},\n{school_name} has received {amount} (Receipt {receipt_no}) on {date}.\nRemaining balance: {balance}. Thank you."],
            [MessageType::PaymentReceipt, 'ur', 'فیس وصولی رسید',
                "السلام علیکم {father_name}،\n{school_name} کو {date} کو {amount} موصول ہو گئے ہیں (رسید نمبر {receipt_no})۔\nبقایا رقم: {balance}۔ شکریہ۔"],
            [MessageType::AbsenceAlert, 'en', 'Absence alert',
                "Assalam-o-Alaikum {father_name},\n{student_name} ({class}) is absent from {school_name} today, {date}. Please inform the school of the reason."],
            [MessageType::AbsenceAlert, 'ur', 'غیر حاضری اطلاع',
                "السلام علیکم {father_name}،\nآپ کا بچہ/بچی {student_name} ({class}) آج {date} کو {school_name} سے غیر حاضر ہے۔ براہ کرم وجہ سے آگاہ کریں۔"],
        ];
    }
}
