<?php

/*
 * Laravel's validation messages in Myanmar, for the rules the public pages use (/apply,
 * /apply/status, "I have a reset code"). A draft for the school to proofread. Any rule not listed
 * falls back to English. Field names come from lang/my/apply.php and lang/my/reset_code.php.
 */
return [
    'accepted' => ':attribute ကို အမှန်ခြစ်ပါ။',
    'after' => ':attribute သည် :date နောက်ပိုင်း ဖြစ်ရပါမည်။',
    'array' => ':attribute မှားယွင်းနေပါသည်။',
    'before' => ':attribute သည် :date မတိုင်မီ ဖြစ်ရပါမည်။',
    'before_or_equal' => ':attribute သည် :date သို့မဟုတ် ထိုမတိုင်မီ ဖြစ်ရပါမည်။',
    'boolean' => ':attribute မှားယွင်းနေပါသည်။',
    'confirmed' => ':attribute နှစ်ခု မတူညီပါ။',
    'date' => ':attribute သည် မှန်ကန်သော ရက်စွဲ မဟုတ်ပါ။',
    'email' => ':attribute သည် မှန်ကန်သော အီးမေးလ်လိပ်စာ ဖြစ်ရပါမည်။',
    'in' => 'ရွေးထားသော :attribute မှားယွင်းနေပါသည်။',
    'integer' => ':attribute သည် ဂဏန်း ဖြစ်ရပါမည်။',
    'max' => [
        'string' => ':attribute သည် စာလုံး :max လုံးထက် မပိုရပါ။',
        'array' => ':attribute သည် :max ခုထက် မပိုရပါ။',
        'file' => ':attribute သည် :max kilobytes ထက် မကြီးရပါ။',
    ],
    'min' => [
        'string' => ':attribute သည် အနည်းဆုံး စာလုံး :min လုံး ရှိရပါမည်။',
    ],
    'password' => [
        'letters' => ':attribute တွင် စာလုံး အနည်းဆုံး တစ်လုံး ပါရပါမည်။',
        'mixed' => ':attribute တွင် စာလုံးအကြီး တစ်လုံးနှင့် စာလုံးအသေး တစ်လုံး အနည်းဆုံး ပါရပါမည်။',
        'numbers' => ':attribute တွင် ဂဏန်း အနည်းဆုံး တစ်လုံး ပါရပါမည်။',
        'symbols' => ':attribute တွင် သင်္ကေတ အနည်းဆုံး တစ်ခု ပါရပါမည်။',
        'uncompromised' => 'ဤ :attribute သည် ပေါက်ကြားဖူးသော စကားဝှက်ဖြစ်သည်။ အခြားတစ်ခု ရွေးပါ။',
    ],
    'regex' => ':attribute ပုံစံ မှားယွင်းနေပါသည်။',
    'required' => ':attribute ကို ဖြည့်ရန် လိုအပ်ပါသည်။',
    'required_if' => ':other သည် :value ဖြစ်လျှင် :attribute ကို ဖြည့်ရန် လိုအပ်ပါသည်။',
    'string' => ':attribute သည် စာသား ဖြစ်ရပါမည်။',
    'attributes' => [],
];
