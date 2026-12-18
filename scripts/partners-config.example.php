<?php
// Exemplo de configuração PRIVADA para /home2/alllogiconline/partners-config.php.
// Não coloque este arquivo dentro de public_html nem o versione com o segredo real.
return [
    'webhook_secret' => 'SUBSTITUA_POR_UM_SEGREDO_ALEATORIO_COMPARTILHADO',
    // Gere com: php -r 'echo password_hash("SENHA_FORTE", PASSWORD_DEFAULT), PHP_EOL;'
    'admin_password_hash' => '',
    // Perfil legal recorrente: sao_paulo_capital ou none.
    'regional_calendar' => 'sao_paulo_capital',
    // Datas excepcionais adicionais (formato YYYY-MM-DD).
    'regional_holidays' => [],
];
