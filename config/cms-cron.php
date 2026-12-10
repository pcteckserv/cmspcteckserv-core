<?php

return [
    'php_binary' => env('CMS_CRON_PHP_BINARY', '/usr/local/bin/php'),
    'log_retention_days' => env('CMS_CRON_LOG_RETENTION_DAYS', 2),
    'queue' => [
        'enabled' => env('CMS_CRON_QUEUE_ENABLED', true),
        'max_time' => 45,
        'max_jobs' => 25,
        'timeout' => 3600,
        'queues' => ['default'],
    ],
    'labels' => [
        'cms:queue:process' => 'Processar tarefas pendentes',
        'cms:backup:run-due' => 'Backups agendados',
        'cms:backup:cleanup' => 'Limpeza de backups',
        'cms:logs:prune' => 'Limpeza de registos técnicos',
        'cms-core:activity-logs:prune' => 'Limpeza de logs de atividade',
        'cms-maintenance-schedule' => 'Manutenção agendada',
        'realstate:payments-reconcile' => 'Reconciliar pagamentos de reservas',
        'realstate:exports-process' => 'Preparar exportações imobiliárias',
        'realstate:distribution-batches' => 'Processar lotes de divulgação',
        'realstate:sync-portals' => 'Sincronizar portais imobiliários',
        'realstate:cleanup-deletions' => 'Limpar ficheiros de imóveis eliminados',
        'agenda:tick' => 'Processar agenda',
        'moloni:tick' => 'Processar integração Moloni',
        'cms-shop:notifications' => 'Recuperar notificações da Loja',
        'cms-shop:privacy' => 'Limpar dados pessoais temporários',
        'cms-shop:carts-prune' => 'Eliminar carrinhos expirados',
        'cms-shop:orders-reconcile' => 'Reconciliar encomendas',
        'cms-shop:payment-events-reconcile' => 'Reconciliar eventos de pagamento',
        'cms-shop:inventory-expire' => 'Expirar reservas de stock',
    ],
];
