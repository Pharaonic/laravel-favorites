<?php

declare(strict_types=1);

return [
    'favoriter' => 'النموذج المُفضِّل',
    'favoritable' => 'النموذج المُفضَّل',
    'unsaved' => ':side [:model] غير محفوظ: احفظه قبل أن يُفضِّل أو يُفضَّل.',
    'no_key' => ':side [:model] ليس له مفتاح أساسي صالح.',
    'key_too_long' => 'طول مفتاح :side [:model] هو :length حرفًا، وجدول المفضلات يخزن مفاتيح حتى :max حرفًا.',
    'type_too_long' => 'طول نوع الربط المتعدد لـ :side [:model] هو :length حرفًا، وجدول المفضلات يخزن أنواعًا حتى :max حرفًا. سجّل اسمًا مستعارًا أقصر باستخدام Relation::morphMap().',
    'table_exists' => 'الجدول [:table] موجود بالفعل، لذا لا تستطيع pharaonic/laravel-favorites إنشاءه. اضبط pharaonic.favorites.table على اسم آخر، أو انقل الجدول الموجود.',
];
