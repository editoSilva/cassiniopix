<?php

return [
    // Client ID e Client Secret ficam no painel (/dash > Gateway de Pagamentos)
    'base_url' => rtrim(env('DIGITOPAY_BASE_URL', 'https://api.progate.tech'), '/'),

    'timeout' => 20,

    /*
     * A documentação (https://api.progate.tech/api-docs) declara estes campos só como "string",
     * sem listar os valores. Confirme com o suporte da DigitoPay; se algum for diferente, ajuste aqui.
     */
    'payment_option' => 'PIX',

    'pix_key_types' => [
        'cpf' => 'CPF',
        'cnpj' => 'CNPJ',
        'email' => 'EMAIL',
        'phoneNumber' => 'TELEFONE',
        'randomKey' => 'CHAVE_ALEATORIA',
    ],

    // Um status fora destas listas mantém a operação pendente e é registrado no log
    'paid_statuses' => ['REALIZADO'],
    'failed_statuses' => ['CANCELADO', 'ERRO', 'EXPIRADO'],
];
