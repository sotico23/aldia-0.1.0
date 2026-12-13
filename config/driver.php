<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Bancos disponibles en Chile para transferencia bancaria
    |--------------------------------------------------------------------------
    |
    | Estos valores se usan como opciones de selector en el campo "Banco"
    | al agregar un método de pago para repartidores.
    |
    */

    'banks' => [
        ['value' => 'banco_de_chile', 'label' => 'Banco de Chile'],
        ['value' => 'bancoestado', 'label' => 'BancoEstado'],
        ['value' => 'santander', 'label' => 'Banco Santander Chile'],
        ['value' => 'bci', 'label' => 'Banco BCI'],
        ['value' => 'itau', 'label' => 'Itaú Corpbanca'],
        ['value' => 'security', 'label' => 'Banco Security'],
        ['value' => 'penta', 'label' => 'Banco Penta'],
        ['value' => 'consorcio', 'label' => 'Banco Consorcio'],
        ['value' => 'ripley', 'label' => 'Banco Ripley'],
        ['value' => 'falabella', 'label' => 'Banco Falabella'],
        ['value' => 'scotiabank', 'label' => 'Scotiabank Chile'],
        ['value' => 'bbva', 'label' => 'BBVA Chile'],
        ['value' => 'coopeuch', 'label' => 'Coopeuch'],
        ['value' => 'internacional', 'label' => 'Banco Internacional'],
        ['value' => 'hsbc', 'label' => 'HSBC Chile'],
        ['value' => 'otro', 'label' => 'Otro banco'],
    ],

];
