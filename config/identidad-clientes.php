<?php

return [
    'escritura_habilitada' => filter_var(env('CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA', false), FILTER_VALIDATE_BOOLEAN),
];
