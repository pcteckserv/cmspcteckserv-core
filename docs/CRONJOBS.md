# Um cron por instalação

O Core 3.7 acrescenta `Sistema → Cronjobs` em `/admin/cronjobs`, abaixo de
Tarefas. O painel fornece o comando calculado para a instalação, o último sinal
do agendador, horários, pausa, próxima execução prevista e histórico de execuções.
As permissões são `core.cronjobs.view` e `core.cronjobs.manage`; o superadmin
conserva acesso integral. A configuração exige sessão, permissão e CSRF.

A partir do Core 3.8.1, **Limpeza de registos técnicos** (`cms:logs:prune`)
corre de hora a hora no mesmo cron principal. Mantém dois dias de execuções
concluídas e sinais dos backups, conservando o último estado de cada tarefa,
o último sinal e execuções em curso. A retenção é configurável por
`CMS_CRON_LOG_RETENTION_DAYS`; auditoria e backups têm políticas separadas.
Consultar [retenção e atualização](core-3.8.1.md).

## Configuração do alojamento

Após instalar a versão e executar as migrations, copiar o comando do painel
**online desse site** para uma única entrada cPanel `* * * * *`. Confirmar o
binário PHP CLI com o fornecedor; `CMS_CRON_PHP_BINARY` permite substituí-lo.
O comando usa `artisan schedule:run`, sem endpoint público nem chave no URL.

O estado recente indica que `schedule:run` foi chamado há menos de cinco minutos,
incluindo chamadas manuais. Não certifica diretamente a entrada no cPanel nem
que todas as tarefas ou trabalhos terminaram com sucesso. Os horários usam o
fuso indicado em cada tarefa; o sinal principal usa o fuso administrativo.

Depois de confirmar o funcionamento, substituir entradas duplicadas de
`schedule:run` e workers antigos da mesma fila. Não combinar o processador cron
com workers externos que usem reservas inferiores ao timeout dos backups.
Se uma instalação já usa Supervisor/Horizon, desativar **Processar tarefas
pendentes** no painel ou configurar `CMS_CRON_QUEUE_ENABLED=false`, conservando
o worker existente com a configuração apropriada. Não executar dois sistemas
de processamento em paralelo sem configurar os seus timeouts e reservas.

Não alterar outros sites, `.env`, APP_KEY ou dependências implicitamente. A
entrada existente da MaxiHome pode continuar a chamar `schedule:run`; só é
necessário confirmar o caminho do PHP e evitar duplicados após a atualização.

## Fila e tarefas longas

`cms:queue:process` é iniciado no fim dos agendamentos, em segundo plano, com
mutex estável e bloqueio de 120 minutos. Não mantém um processo permanente.
Cada ciclo termina quando a fila fica vazia, após 25 trabalhos ou após 45
segundos entre trabalhos. Um trabalho já iniciado pode demorar até 3600
segundos; não é interrompido aos 45 segundos. Em Linux, verificar o suporte
PCNTL e os limites de execução/processos do alojamento para garantir esse timeout.

Suporta a ligação de fila padrão `database` ou `redis`. Desde 3.7.1, quando o
driver padrão é `sync`, `null`, `deferred`, `background` ou `failover`, os novos
backups usam a ligação `database` e o processador cron drena essa mesma ligação.
Exige a ligação database configurada e a tabela da fila instalada; nunca executa
o backup no processo web como alternativa. Outros jobs mantêm a configuração
original. Para database, inclui as filas encontradas na tabela
configurada, pela ordem do trabalho mais antigo. Para Redis, declarar os nomes
em `cms-cron.queue.queues`. Outras ligações mantêm os seus workers existentes.
Redis não é certificado por um teste de integração apenas em SQLite/MySQL.

O comando deve correr num processo Artisan próprio. Antes de abrir a ligação,
ajusta a reserva desse processo para, no mínimo, timeout + 60 segundos. Recusa
reutilizar uma ligação já aberta no mesmo processo, em vez de prometer uma
reserva que já não conseguiria aplicar. A pausa não cancela trabalhos já na fila.
O resultado do ciclo não substitui os resultados individuais em Tarefas/Backups.

Usar uma cache persistente partilhada pelos processos dessa instalação (file,
database ou Redis); a cache `array` é adequada a testes, não a estes bloqueios
entre processos. Em Redis, não configurar `block_for=0` (espera indefinida);
usar uma leitura não bloqueante para conservar os ciclos curtos. Trabalhos com
timeouts superiores a 3600 segundos exigem workers dedicados e reservas próprias.

Os planos de backup continuam a definir o horário e a retenção em Backups.
O agendador reserva a próxima ocorrência antes de colocar o pedido na fila,
numa transação, evitando repetir a mesma ocorrência a cada minuto enquanto o
backup demora. Uma falha de ligação FTPS não é resolvida pelo cron.

## Integração dos plugins

O Core adota os eventos Laravel já registados em `Schedule`, sem copiar os
comandos nem a lógica de negócio dos plugins. Comandos Artisan e callbacks
nomeados são identificados; os argumentos dos comandos não são publicados no
painel. Prefixos `plugin:`, `cms-plugin:` e `cms:plugin:` são associados ao slug
registado no catálogo. As tarefas dos plugins inativos, com dependências
inativas ou migrations PHP pendentes ficam indisponíveis. O Core não executa
as migrations automaticamente nem interpreta a execução como envio concluído.

Plugins novos devem registar os seus eventos em todos os contextos, usando
`callAfterResolving(Schedule::class, ...)`, e usar uma identidade única e estável.
Para nomes que não seguem estes prefixos, callbacks sem nome ou condições de
disponibilidade adicionais, usar a API explícita depois de criar o evento:

```php
$event = $schedule->command('example:reconcile')->hourly()->withoutOverlapping();
app(\Pcteckserv\CmsCore\Services\Cron\CronRegistry::class)->describe(
    $event,
    key: 'example.reconcile',
    label: 'Reconciliar operações',
    plugin: 'example',
    available: fn () => Schema::hasTable('example_operations'),
);
```

Não registar o mesmo comando duas vezes com uma identidade igual. Dar nomes
distintos aos eventos que representem tarefas diferentes; o segundo evento
ambíguo não é configurável pelo gestor. Shell arbitrário e callbacks sem nome
não são adotados implicitamente. A página só modifica expressão cron de cinco
campos, fuso e estado; não cria comandos ou código a partir de dados do utilizador.

Antes de atualizar plugins que precisem de funcionar com Cores anteriores,
proteger o uso da API nova com `class_exists` ou declarar Core >= 3.7. Os plugins
atuais com agendamentos reconhecidos não precisam de nova versão para aparecer.

## Atualização e limites

As migrations apenas acrescentam tabelas de configuração, execuções e sinal.
Sem configurações guardadas, conservam-se expressões e fusos existentes.
Antes das migrations, a configuração/histórico ficam indisponíveis e os
agendamentos anteriores continuam operacionais. Uma frequência vazia repõe a
predefinição do evento. As alterações aplicam-se no próximo processo do cron,
sem interromper trabalhos em curso.

Um evento não executado por sobreposição não é registado como concluído.
Eventos em segundo plano só terminam no histórico quando `schedule:finish`
confirma o resultado. Um processo morto pode deixar uma execução sem fim;
consultar logs e o estado da fila antes de repetir. O histórico não guarda
saída de comandos, credenciais ou texto de exceções. A tarefa horária de limpeza
aplica a retenção dos registos técnicos, preservando o último estado de cada
tarefa e os registos sem fim confirmado.

Esta funcionalidade pertence à linha Core 3 / Laravel 13 / PHP 8.3–8.5.
Não migra Turkesa/StudioFranco para este Core nem altera a linha própria da CG.
