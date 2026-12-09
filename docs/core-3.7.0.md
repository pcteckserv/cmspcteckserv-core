# Core 3.7.0 — gestor de cronjobs

Evolução autorizada em 09/12/2026 para a linha Core 3. O alojamento passa a
precisar de uma única entrada `* * * * *` que chama `artisan schedule:run`.
Em **Sistema → Cronjobs**, abaixo de Tarefas, o administrador consulta o
último sinal, agrupa os agendamentos por plugin, altera a expressão cron e o
fuso, pausa tarefas e consulta o histórico de 30 dias. Não cria comandos shell
a partir do painel. [Configuração e API](CRONJOBS.md).

## Comportamento e compatibilidade

- Reutiliza os eventos Schedule dos plugins instalados. Não copia serviços,
  jobs ou tabelas de clientes. Mantém horários e fusos existentes sem overrides.
- Impede a execução de agendamentos reconhecidos de plugins inativos, com
  dependências inativas ou migrations PHP pendentes. Plugins com identidades
  diferentes dos prefixos documentados podem usar `CronRegistry::describe`.
- O último sinal regista chamadas ao agendador, incluindo chamadas manuais;
  não certifica a configuração no cPanel. Expira visualmente após cinco minutos.
- `cms:queue:process` drena a ligação padrão database/redis em ciclos limitados,
  sem processo permanente, com bloqueio contra sobreposição. Reservas maiores
  que o timeout protegem os backups longos. Não combinar com workers antigos
  que usem reservas mais curtas. Redis exige os nomes das filas configurados.
- Uma execução de backup agendada é reservada numa transação antes do dispatch.
  Antes, dois ciclos podiam colocar o mesmo plano vencido duas vezes na fila
  enquanto o primeiro trabalho ainda não tinha terminado. O teste de regressão
  falha com o comando 3.6.2 (dois pedidos) e passa com esta versão (um pedido).
- O registo histórico começa depois de adquirido o mutex. Um evento bloqueado
  não é apresentado como concluído. Tarefas em segundo plano só terminam no
  histórico após `schedule:finish`; trabalhos individuais conservam o resultado
  próprio em Tarefas/Backups. Interrupções sem confirmação podem deixar um
  registo sem fim e devem ser investigadas nos logs.
- Autorização separada: `core.cronjobs.view` e `core.cronjobs.manage`, com CSRF
  e auditoria das alterações. Superadmin conserva acesso integral. O histórico
  não guarda a saída dos comandos nem credenciais ou texto de exceções.
- Antes da existência da base de dados ou das novas tabelas, o Core continua a
  arrancar e a manter os agendamentos anteriores, sem configuração/histórico.

Requer PHP 8.3–8.5 e Laravel 13. A dependência cron-expression ^3.6 é agora
explícita; já fazia parte das combinações Laravel ensaiadas. Os plugins com
agendamentos reconhecidos não precisam de nova versão. Starters e snapshots
não são republicados implicitamente; o gestor fica disponível após instalar
este Core. Turkesa e StudioFranco pertencem a outro Core e não são migrados.

## Atualização

1. Preparar backup e atualizar o Core pelo painel habitual, preservando ambiente,
   APP_KEY, identidade, conteúdos, uploads e os restantes módulos instalados.
2. Executar as migrations previstas pelo atualizador. A nova migration apenas
   acrescenta `cms_cron_settings`, `cms_cron_runs` e `cms_cron_heartbeats`.
   Não prometer rollback de migrations já executadas; conservar o procedimento
   normal de manutenção e recuperação da instalação.
3. Consultar `/admin/cronjobs` online. Copiar o comando calculado no próprio
   alojamento e confirmar o PHP CLI. A entrada já existente da MaxiHome para
   `schedule:run` por minuto pode ser mantida se os caminhos forem corretos.
4. Confirmar o sinal e os resultados das tarefas. Remover duplicações do cron
   e substituir workers antigos apenas após validar este processamento. A
   fila pode conter trabalhos anteriores, que passam a ser processados.
   Instalações com Supervisor/Horizon podem pausar o processador cron e manter
   a sua infraestrutura de fila.

Os horários dos planos de backup continuam em Backups; esta página controla
quando são verificados. O cron não altera a conectividade FTPS do alojamento.

## Validação

Ensaios em 09/12/2026, exclusivamente em cópias privadas e bases sintéticas.
Host novo preparado com `php tools/prepare-test-host.php <pasta> 3.7.0` e
dependências instaladas com Composer real. Os seis perfis passaram a suite
completa com `--no-coverage --fail-on-warning --fail-on-notice
--fail-on-deprecation`, `CMS_CORE_TEST_APP` e `CMS_COMPOSER_BINARY` definidos.

| PHP | SQLite | MariaDB 11.4.8, bases descartáveis |
| --- | --- | --- |
| 8.3.36 | 372 testes / 1947 asserções | 372 testes / 1947 asserções |
| 8.4.27 | 372 testes / 1947 asserções | 372 testes / 1947 asserções |
| 8.5.12 | 372 testes / 1947 asserções | 372 testes / 1947 asserções |

Laravel 13.46.0 no host SQLite/PHP 8.4 novo; Laravel 13.43.0 nos restantes
perfis. Sem erros, falhas ou testes ignorados na matriz Core. As bases MariaDB
usam exclusivamente `cms_core_test_370_83`, `cms_core_test_370_84` e
`cms_core_test_370_85`, na instância de ensaio em loopback. Relatórios locais:
`output/core370-validation/final-core*.xml` e `matrix-final.json`.

`CronjobsTest` acrescenta 16 testes / 73 asserções: visitante, funcionário sem
permissão, leitura sem escrita, superadmin, CSRF, validação, pausa, reposição
dos horários, plugins/dependências desativados, disponibilidade explícita,
mutex, falhas, conclusão em segundo plano, falta de tabelas/base de dados e
reserva de um backup pendente sem duplicação. A tentativa de configurar uma
tarefa inexistente é recusada e as alterações autorizadas ficam auditadas.

Outras verificações:

- `node --test tests/Js/*.test.mjs`: 8 testes aprovados.
- Lint dos 11 ficheiros PHP/Blade alterados e `git diff --check`: aprovados.
- Manifesto: 400 ficheiros; `php tools/verify-release.php . 3.7.0` aprovado.
  Arquivos Git canónico (`git -c core.autocrlf=false archive`) e Windows
  verificados com os mesmos 400 hashes normalizados, sem erros LF/CRLF.
- Comando antigo 3.6.2: o teste dirigido reproduz dois pedidos para o mesmo
  plano em dois ciclos. Comando novo: um pedido, com a mesma ocorrência já
  reservada antes de voltar a consultar planos vencidos.
- Ensaio real de `schedule:run`, cache file e fila database: trabalho sintético
  executado uma vez no processo em segundo plano, fila vazia, zero falhas,
  sinal registado e histórico concluído com código 0. Em `APP_ENV=testing`, o
  Laravel não reencaminha os eventos Symfony do mesmo modo; o ensaio real usa
  ambiente local isolado e mailer array. Nenhum email real foi enviado.
- Arranque com um ficheiro SQLite deliberadamente ausente: aprovado, sem
  exigir as tabelas cron antes da instalação.
- Atualização 3.6.2 → 3.7.0 em cópias MaxiHome e CG: preservados ID, hash da
  palavra-passe, superadmin, 2FA cifrado, opções, ficheiro privado, versões dos
  restantes plugins e credenciais cifradas do destino de backup. Novas
  configurações cron inicialmente vazias. Registadas 17 tarefas na MaxiHome
  e 15 na combinação privada da CG.
- MaxiHome, Laravel 13.36.0: suite completa **745 testes / 8626 asserções**,
  sem erros, falhas ou ignorados. `npm ci --ignore-scripts` e `npm run build`
  concluídos na cópia; permanecem avisos Sass das dependências existentes.
- CG, Laravel 13.36.0: **143 testes / 740 asserções**, sem erros ou falhas,
  com os **12 skips de instalador dependentes de configuração**, já existentes
  na referência 3.6.2. A combinação é a cópia privada previamente validada;
  não certifica igualdade com o vendor original da instalação CG.
- As primeiras tentativas das suites dos sites detetaram Composer ausente no
  ambiente de ensaio e assets anteriores à troca de pacote. Configurou-se
  `DEPLOY_COMPOSER_PHAR`, compilou-se a cópia MaxiHome e repetiram-se as suites
  completas; os resultados acima são os finais, não os ensaios incompletos.
- Novo painel, configuração autorizada, permissões e CSRF: 1 teste / 14
  asserções em cada cópia MaxiHome, CG, CPL e Varajão. Smoke adicional de página
  pública, login, redirecionamento pós-login e rotas administrativas aprovado
  nos quatro consumidores. CPL usa Laravel 13.40.0; Varajão, 13.43.0.
- Inspeção visual de HTML renderizado pela cópia MaxiHome: computador e largura
  de 390 pixels, com os estilos administrativos existentes. Não é uma inspeção
  do site em produção. As suites completas de CPL e Varajão não foram repetidas.

As versões exatas dos plugins dos consumidores e os resultados detalhados
estão nos artefactos locais `versions.json`, `consumers-final.json` e
`FINAL-REPORT.json`. Não se alteraram `.env`, dados, dependências ou assets dos
sites originais. A atualização não envia comunicações reais nos ensaios.
Redis, timeouts PCNTL e permissões de processos do alojamento não são
certificados por estes testes Windows/database; ver os limites de configuração
em CRONJOBS.md. A publicação Git não equivale à instalação em produção.

## Ficheiros alterados

`README.md`, `composer.json`, `core-release.json`, `config/cms-cron.php`,
`database/migrations/2026_12_09_000001_create_cms_cron_tables.php`,
`docs/CRONJOBS.md`, `docs/core-3.7.0.md`,
`resources/views/admin/cronjobs/index.blade.php`,
`resources/views/admin/layouts/app.blade.php`, `routes/web.php`,
`src/CmsCoreServiceProvider.php`, `src/Console/ProcessCronQueueCommand.php`,
`src/Console/RunDueBackupsCommand.php`,
`src/Http/Controllers/Admin/CronjobsController.php`,
`src/Services/Cron/CronRegistry.php` e `tests/Feature/CronjobsTest.php`.
