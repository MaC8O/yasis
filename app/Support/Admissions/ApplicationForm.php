<?php

namespace App\Support\Admissions;

use Illuminate\Support\HtmlString;

/**
 * The school's 2026-2027 Application Form as data (sdp_doc/YASIS_Online_Registration.md, section
 * 2): the checklist items, which of them take an upload, the choices, and the agreement wording a
 * new registration period starts from. The Myanmar wording of Parts III and IV isn't in the
 * repository yet; the Registrar can type it into a period, and until then the form shows English.
 */
final class ApplicationForm
{
    public const GENDERS = ['Male', 'Female'];

    public const BLOOD_TYPES = ['A', 'B', 'AB', 'O', "Don't know"];

    public const APPLICANT_TYPES = ['new' => 'New student', 'returning' => 'Former YAS student returning'];

    /** Contact roles, in the form's order. */
    public const CONTACT_ROLES = ['father' => 'Father', 'mother' => 'Mother', 'other' => 'Other guardian'];

    /**
     * Part II. `upload` is the form's file field for the item (M8: optional), or null for a tick only.
     *
     * @var array<string, array{label: string, applies: string, upload: ?string}>
     */
    public const CHECKLIST = [
        '2.1' => ['label' => 'Latest academic report (CPR), original, from the previous school', 'applies' => 'New students', 'upload' => 'cpr'],
        '2.2' => ['label' => 'Character recommendation from the previous school (administrator, subject or class teacher)', 'applies' => 'New students', 'upload' => 'character'],
        '2.3' => ['label' => 'Copy of the birth certificate', 'applies' => 'KG students', 'upload' => 'birth_certificate'],
        '2.4' => ['label' => 'Refundable deposit of 20,000 MMK, refunded only on leaving the school with the clearance form. Paid at school, never online', 'applies' => 'New students', 'upload' => null],
        '2.5' => ['label' => 'Three current passport-size colour photographs', 'applies' => 'New students', 'upload' => 'photos'],
        '2.6' => ['label' => 'Recommendation letter from the church pastor and baptismal or child dedication certificate', 'applies' => "If the student's parents are SDA", 'upload' => 'church'],
        '2.7' => ['label' => 'General medical certificate, taken within three months', 'applies' => 'All students', 'upload' => 'medical'],
        '2.8' => ['label' => 'Must be able to use online platforms (Viber, Telegram, Zoom) and attend on-campus teaching', 'applies' => 'All students', 'upload' => null],
    ];

    /** The grade codes whose children bring a birth certificate (item 2.3). */
    public const KG_CODES = ['KG1', 'KG2'];

    /** Items for new students only (2.4 deposit, 2.5 photos; section 11.2). */
    public const NEW_ONLY = ['2.4', '2.5'];

    /** The denomination that shows the baptism date (1.10). */
    public const SDA = 'Seventh-day Adventist';

    /** The religion choices on the form; "Other" lets the family write their own. */
    public const RELIGIONS = ['Christian', 'Buddhist', 'Muslim', 'Hindu', 'Other'];

    public const DENOMINATIONS = [self::SDA, 'Other'];

    /**
     * The checklist items shown to this child (section 11.2): 2.3 only for KG1 and KG2, 2.4 and 2.5
     * only for a new student. Every other item, 2.6 included (its label carries its condition), is
     * always shown.
     *
     * @return list<string>
     */
    public static function checklistFor(?string $applicantType, ?string $gradeCode): array
    {
        return array_values(array_filter(array_keys(self::CHECKLIST), function (string $code) use ($applicantType, $gradeCode) {
            if ($code === '2.3') {
                return in_array($gradeCode, self::KG_CODES, true);
            }
            if (in_array($code, self::NEW_ONLY, true)) {
                return $applicantType !== 'returning';
            }

            return true;
        }));
    }

    /**
     * A checklist item's wording in the page's language (lang/<locale>/apply.php "checklist"). The
     * item codes contain a dot, so they are read from the array, not with a dotted key.
     */
    public static function itemText(string $code, string $part = 'label'): string
    {
        $items = __('apply.checklist');

        return is_array($items) ? ($items[$code][$part] ?? self::CHECKLIST[$code][$part === 'label' ? 'label' : 'applies']) : self::CHECKLIST[$code]['label'];
    }

    /** Item 2.8 must be ticked: it is a condition, not a document. */
    public const REQUIRED_TICKS = ['2.8'];

    /**
     * The step of the form (1 Student, 2 Parents and guardian, 3 Documents, 4 Agreements) that a
     * field's name belongs to. Used to show a refused submission's errors on their steps, and by
     * the tests. The Review step (5) has no fields of its own.
     */
    public static function stepOf(string $key): int
    {
        return match (true) {
            str_starts_with($key, 'father'), str_starts_with($key, 'mother'), str_starts_with($key, 'other'), $key === 'main_contact' => 2,
            str_starts_with($key, 'checklist'), str_starts_with($key, 'documents') => 3,
            str_starts_with($key, 'agree'), str_contains($key, 'signature'), $key === 'nrc_number', $key === 'wording_hash' => 4,
            default => 1,
        };
    }

    /** Documents only the Registrar and the Principal may open: 2.6 shows the family's religion. */
    public const SENSITIVE_DOCUMENTS = ['2.6'];

    public const MAX_FILE_BYTES = 5 * 1024 * 1024;

    public const MAX_FILES = 10;

    /** The whole request, files and fields (10 files of 5 MB plus the form). */
    public const MAX_REQUEST_BYTES = 55 * 1024 * 1024;

    /** Fields shown only to the Registrar and the Principal, and left out of the CSV (section 7). */
    public const SENSITIVE_FIELDS = ['religion', 'denomination', 'baptism_date', 'ethnicity', 'blood_type', 'nrc_number'];

    /** The upload field name for each checklist item that takes one. */
    public static function uploadFields(): array
    {
        return collect(self::CHECKLIST)->filter(fn ($i) => $i['upload'])->mapWithKeys(fn ($i, $code) => [$i['upload'] => $code])->all();
    }

    /**
     * The wording a new period starts from when there is no earlier period to copy.
     *
     * @return array{student: list<array{code: string, en: string, my: string}>, parent: array{en: string, my: string}}
     */
    public static function defaultAgreementTexts(): array
    {
        $student = [
            '3.1' => 'I do not indulge in smoking, vaping, chewing pan or tobacco, or in the use of narcotics and alcoholic beverages.',
            '3.2' => 'I will uphold Biblical principles of life and conduct.',
            '3.3' => 'I will take Christian religious instruction and attend religious meetings.',
            '3.4' => 'I understand and agree to study Moral (Value Education) which is incorporated in the curriculum.',
            '3.5' => 'I will uphold the dress standards of the school including the non-use of jewelry, rings, make-up, hair dyeing and other eye-catching fashions.',
            '3.6' => 'I will abide by the rule that bringing electronic gadgets (smart phone, mobile phone, ear phone, laptop, iPad, tablet, etc.) to school is prohibited.',
            '3.7' => 'I will abide by all the rules and regulations of the school and conform to any decision taken by the faculty if I fail to keep any of them.',
            '3.8' => 'I understand that attending this school is a privilege, not a right, and will support it by being an excellent student.',
            '3.9' => 'I understand that bullying (physical, social media, verbal and harassment, individual or group) is prohibited and is a serious violation of the school code of conduct.',
            '3.10' => 'I will study the student handbook (issued by the school) and comply accordingly.',
        ];

        $myanmar = [
            '3.1' => 'ကျွန်ုပ်သည် ဆေးလိပ်သောက်သုံးခြင်း၊ e-cigarette, ကွမ်းယာ (သို့) ဆေးရွက်ကြီးစားခြင်း/ငုံခြင်း၊ သို့မဟုတ် မူးယစ်ဆေးဝါးများနှင့် အရက်/ ယမကာများ သောက်သုံးခြင်း စသည်တို့၌ မွေ့လျော်ခြင်းမပြုပါ။',
            '3.2' => 'ကျွန်ုပ်သည်သမ္မာကျမ်းစာပါ ဘဝ၏အခြေခံကိုယ်ကျင့်တရားနှင့် အမူအကျင့်တို့ကို ထိန်းသိမ်းပါမည်။',
            '3.3' => 'ကျွန်ုပ်သည် ခရစ်ယာန်ဘာသာ၏ သွန်သင်ချက်များကို နာယူခြင်းနှင့် ဘာသာရေးအစည်းအဝေးများကို တက်ရောက်ပါမည်။',
            '3.4' => 'ကျွန်ုပ်သည် သင်ရိုးညွှန်းတမ်းပါ Moral (Value Education) ဘာသာရပ်ကို သင်ယူရန် သဘောတူပါသည်။',
            '3.5' => 'ကျွန်ုပ်သည် ကျောင်းမှ သတ်မှတ်ထားသော ဝတ်စုံစံနှုန်းများကို ထိန်းသိမ်းပါမည်၊ အောက်ပါ အရာများကို ရှောင်ရှားပါမည် ဥပမာ- လက်ဝတ် လက်စားများ၊ လက်စွပ်၊ မိတ်ကပ်၊ ဆံပင်အရောင်ဆိုးခြင်းနှင့် အခြား မျက်စိကို ဖမ်းစားသော ဖက်ရှင်များ။',
            '3.6' => 'ကျွန်ုပ်သည် ကျောင်းတော်ြကီးမှ တားမြစ်ထားသော (smart phone, mobile phone, ear phone, laptop, ipad, tablet, etc...) များကို ကျောင်းသို့ မယူဆောင်လာရန် လိုက်နာပါမည်။',
            '3.7' => 'ဤ ကျောင်းတက်ရောက်နေစဉ် ကာလ အတွင်း ကျွန်ုပ်သည် ကျောင်းတော်က ချမှတ်ထားသော စည်းမျဉ်းစည်းကမ်းများကို လိုက်နာပါမည်၊ အကယ်၍ စည်းကမ်း တစ်စုံတစ်ရာ ဖောက်ဖျက်မှုရှိပါက ကျောင်းဆရာ၊ ဆရာမများ၏ ဆုံးဖြတ်ချက်များကို ကြည်ဖြူစွာ နာခံပါမည်။',
            '3.8' => 'ဤကျောင်းတက်ခွင့်ရခြင်းသည် အခွင့်အရေးအတွက်မဟုတ်ဘဲ အခွင့်အလမ်းတစ်ခုဖြစ်သည့်အတွက် အကျွန်ုပ်သည် အကောင်းဆုံးသော ကျောင်းသူ/သား တစ်ဦးအဖြစ် ပံ့ပိုးပါမည်။',
            '3.9' => 'တစ်ဦးချင်း သို့မဟုတ် အဖွဲ့လိုက်နှင့် အနိုင်ကျင့်ခြင်း (ကိုယ်ထိလက်ရောက်၊ ဆိုရှယ်မီဒီယာ၊ နှုတ်ဖြင့်) ကို တားမြစ်ထားပြီး၊ ၎င်းလုပ်ရပ်သည် ကျောင်းကျင့်ဝတ်စည်းကမ်းကို ပြင်းထန်စွာ ချိုးဖောက်ကြောင်း ကျွန်ုပ်နားလည်ပါသည်။',
            '3.10' => 'ကျောင်းတော်က ထုတ်ဝေသည့် ကျောင်းသား လက်စွဲစာအုပ်ကို ကျွန်ုပ်လေ့လာပြီး ဖော်ပြထားသည့်အတိုင်း လိုက်နာပါမည်။',
        ];

        return [
            'student' => collect($student)->map(fn ($en, $code) => ['code' => (string) $code, 'en' => $en, 'my' => $myanmar[$code] ?? ''])->values()->all(),
            'parent' => [
                'en' => 'I desire that my child study in this school. **Therefore, I understand that my child\'s admission and continuance in the school depend on his/her adherence to the rules and regulations of the school, and I will cooperate and conform to the decisions taken by the school for any upcoming issue.** I agree to pay all the educational and other expenses incurred by my child for the academic year in due dates.',
                'my' => 'ကျွန်ုပ်၏ ကလေးကို ဤကျောင်းတော်၌ ပညာသင်ယူစေရန် ဆန္ဒရှိပါသည်။ **ထို့ကြောင့်၊ ကျွန်ုပ်ကလေး၏ ကျောင်းဝင်ခွင့်ရရှိရေးနှင့် ဆက်လက်ပညာတော် သင်ကြားခွင့် ရရှိရေး သည် ကျောင်းတော်က သတ်မှတ်သည့် စည်းမျဉ်းစည်းကမ်းများကို လိုက်နာမှုအပေါ်မူတည်သည်ကို အပြည့်အဝ နားလည်ပါသည်။ ဖြစ်လာနိုင်ခြေရှိသော ပြဿနာနှင့် ပတ်သက်၍ ကျွန်ုပ်သည် ကျောင်းတော်နှင့် ပူးပေါင်း၍ ကျောင်းတော်က ချမှတ်သည့် ဆုံးဖြတ်ချက်များကို လိုက်နာပါမည်။** သတ်မှတ်ထားသည့် ကာလအတွင်း ကျောင်း၏ ဝန်ဆောင်ခနှင့် လစဉ်ကြေးများအားလုံးကို ပေးဆောင်ရန် သဘောတူပါသည်။',
            ],
        ];
    }

    /**
     * Agreement wording as HTML: everything escaped, then **text** shown in bold. Nothing else
     * is let through, so HTML or script typed into a period's wording shows as plain text.
     */
    public static function emphasis(?string $text): HtmlString
    {
        return new HtmlString(preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', e((string) $text)));
    }
}
