<?php

/*
| Hindi strings for the browser scripts: DataTables, Select2 and the t('...') strings in public/js and the page scripts.
| The 'js' keys are the English text used in the scripts; anything missing stays in English.
*/

return [
    'datatables' => [
        'emptyTable' => 'तालिका में कोई डेटा उपलब्ध नहीं है',
        'info' => '_TOTAL_ प्रविष्टियों में से _START_ से _END_ तक दिखा रहे हैं',
        'infoEmpty' => '0 प्रविष्टियों में से 0 से 0 तक',
        'infoFiltered' => '(कुल _MAX_ प्रविष्टियों में से छाँटा गया)',
        'lengthMenu' => '_MENU_ प्रविष्टियाँ दिखाएँ',
        'loadingRecords' => 'लोड हो रहा है…',
        'processing' => 'प्रोसेस हो रहा है…',
        'search' => 'खोजें:',
        'zeroRecords' => 'कोई मिलती-जुलती प्रविष्टि नहीं मिली',
        'paginate' => ['first' => 'पहला', 'last' => 'अंतिम', 'next' => 'अगला', 'previous' => 'पिछला'],
        'aria' => ['sortAscending' => ': बढ़ते क्रम में लगाने के लिए सक्रिय करें', 'sortDescending' => ': घटते क्रम में लगाने के लिए सक्रिय करें'],
    ],
    'select2' => [
        'noResults' => 'कोई परिणाम नहीं मिला',
        'searching' => 'खोज रहे हैं…',
        'loadingMore' => 'और लोड हो रहा है…',
        'inputTooShort' => 'कृपया और अक्षर लिखें',
    ],
    'js' => require __DIR__.'/ui_js.php',
];
