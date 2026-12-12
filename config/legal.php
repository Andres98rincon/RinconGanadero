<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Documentos legales
    |--------------------------------------------------------------------------
    |
    | Versión vigente de los términos de uso y la política de tratamiento de datos. Cuando cambie el texto de
    | los documentos, actualice la versión y la fecha: cada usuario guarda la versión que aceptó.
    |
    */

    'version' => '2026-12-11',

    'updated_at' => '2026-12-11',

    /*
    |--------------------------------------------------------------------------
    | Responsable del tratamiento
    |--------------------------------------------------------------------------
    |
    | Datos de la persona o empresa dueña de la plataforma (Ley 1581 de 2012). Se configuran en el .env de
    | producción; los que estén vacíos no se muestran en los documentos.
    |
    */

    'company' => env('LEGAL_COMPANY_NAME', env('APP_NAME', 'Rincón Ganadero')),

    'tax_id' => env('LEGAL_TAX_ID'),

    'address' => env('LEGAL_ADDRESS'),

    'city' => env('LEGAL_CITY'),

    'email' => env('LEGAL_EMAIL', env('MAIL_FROM_ADDRESS')),

    'phone' => env('LEGAL_PHONE'),

];
