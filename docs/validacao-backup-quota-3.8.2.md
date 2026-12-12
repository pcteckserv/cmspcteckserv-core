# Core 3.8.2 — limite dos destinos de backups e ajuda

## Comportamento

Alteração autorizada no Core comum em 12/12/2026. A fonte 3.8.1 não tinha quota de destino; o template já colocava a ajuda depois de «Ver site», mas o posicionamento dependia do CSS compilado instalado pelo consumidor. A correção do template inclui regras com precedência sobre as antigas regras de posicionamento do balão, sem exigir recompilar assets para essa posição.

O painel apresenta ocupação, data da consulta, percentagem e espaço disponível dentro de um limite configurável em GB decimais. Aceita vírgula ou ponto. Campo vazio desativa a quota; instalações anteriores conservam o comportamento até o administrador configurar um limite. Não é imposta uma quota arbitrária de 20 GB.

A contagem consulta os ficheiros efetivamente visíveis na pasta configurada, incluindo subpastas e ficheiros sem histórico na base de dados. FTP/FTPS exige MLSD com tamanhos verificáveis. Google percorre páginas e subpastas acessíveis à autorização `drive.file`; não mede ficheiros aos quais a aplicação não tem acesso nem a quota global da conta Google. Discos Laravel usam a listagem recursiva e os tamanhos do adaptador. O valor não representa espaço livre físico do servidor nem elimina a possibilidade de falta de espaço causada por outros utilizadores.

Backups que usam o destino verificam a quota antes de construir o ZIP e novamente antes do envio, usando o tamanho real do arquivo. Um destino cheio impede a construção. Um arquivo que não cabe impede o envio e a conservação local no modo local + remoto. A falha fica no histórico e usa os alertas existentes; não apaga backups para abrir espaço. A retenção mantém o contrato anterior. Uma quota não verificável bloqueia a operação e invalida a medição anterior. Backups apenas locais não usam um destino remoto e conservam o comportamento anterior. O bloqueio existente serializa os backups desta instalação; não reserva espaço contra escritores externos ou outros sites que partilhem uma pasta.

## Segurança e atualização

POST autenticado, CSRF e `backups.configure` para guardar o limite e atualizar a medição. O cartão respeita `backups.view`. Superadmin conserva acesso. Valores negativos e excessivos são recusados. A configuração da quota não altera credenciais, protocolos nem caminhos. Sem fornecedores novos, comunicações reais ou alterações aos sites originais.

A migration acrescenta três colunas opcionais à tabela central de destinos, sem copiar registos ou alterar IDs e passwords cifradas. Executar migrations na atualização antes de abrir o painel atualizado. O teste de passagem recria a estrutura anterior e confirma identidade e credenciais preservadas. Não foi ensaiada instalação via painel de atualizações nesta preparação.

## Ficheiros

- `README.md`
- `database/migrations/2026_12_12_000001_add_backup_destination_quota.php`
- `src/Models/BackupDestination.php`
- `src/Services/Backups/BackupQuotaException.php`
- `src/Services/Backups/BackupStorageService.php`
- `src/Services/Backups/BackupManager.php`
- `src/Services/Backups/FtpBackupService.php`
- `src/Services/Backups/GoogleDriveBackupService.php`
- `src/Http/Controllers/Admin/BackupsController.php`
- `routes/web.php`
- `resources/views/admin/backups/index.blade.php`
- `resources/views/admin/backups/storage.blade.php`
- `resources/views/admin/partials/help-widget.blade.php`
- `tests/Feature/BackupStorageQuotaTest.php`
- `core-release.json` (manifesto candidato)
- Este relatório.

## Validação local

Host novo isolado: `output/core-quota-20261212`, criado por `tools/prepare-test-host.php` e instalado com Composer real. PHP 8.4.27, Laravel 13.46.0, PHPUnit 12.5.48, SQLite em memória; sem plugins. Fonte inicial Core 3.8.1, alterações candidatas a 3.8.2. Contratos Composer mantidos: PHP ^8.3, Illuminate ^13.0. Nenhuma certificação de linhas Core 2.

- `php <host>/vendor/phpunit/phpunit/phpunit -c phpunit.xml --no-coverage --filter 'BackupStorageQuotaTest|AdminHeaderTest|BackupManagementTest|BackupContentsTest|BackupGoogleTest' --fail-on-warning --fail-on-notice --fail-on-deprecation`: 41 testes, 191 asserções aprovadas. Abrange os testes existentes de backups, Google simulado, cabeçalho, quota, permissões e passagem da migration.
- Após simplificar para duas verificações por backup, repetidos `BackupStorageQuotaTest|BackupContentsTest`: 17 testes, 78 asserções aprovadas.
- `node --test tests/Js/*.test.mjs`: 13 testes aprovados.
- Lint PHP dos ficheiros alterados e `git diff --check`: sem erros.
- A mesma regressão de 41 testes/191 asserções passou em PHP 8.5.12/Laravel 13.46.0 e PHP 8.3.36/Laravel 13.43.0 (este último num host de testes isolado já existente, `output/core-backups-mysql-host83`, usando SQLite em memória). Não representa a suite completa nessas combinações.
- `php tools/build-release-manifest.php 3.8.2` e `php tools/verify-release.php . 3.8.2`: 408 ficheiros, `valid: true`. Repetida a verificação numa cópia exportada em `output/core-quota-export-382`: `valid: true`. Não equivale ao arquivo Git canónico.
- Validação final de payloads inválidos (incluindo arrays): repetidos os dez testes de quota nas três versões PHP, 41 asserções aprovadas em cada uma; lint e integridade repetidos após a alteração.
- Suite completa PHP 8.4/SQLite: 399 testes, 2056 asserções, zero erros, cinco falhas, sem testes omitidos (`output/core-quota-full-final.xml`). Executada com `CMS_COMPOSER_BINARY` real e `COMPOSER_DISABLE_NETWORK=1`; o Composer recusou os clones Git de fixtures locais por não ter a referência em cache. Esta execução completa não ficou verde. Os cinco casos foram repetidos sem essa restrição e com cache isolada, sem mudar código do atualizador:
  - `CompatibleCoreUpdaterTest::test_ftp_deployment_without_git_is_reinstalled_only_in_stage`
  - `CompatibleCoreUpdaterTest::test_deployment_with_internal_composer_package_link_updates_using_independent_files`
  - `CompatibleCoreUpdaterTest::test_archived_plugins_can_be_removed_after_core_update_with_v_prefixed_version`
  - `CompatibleCoreUpdaterTest::test_snapshot_moves_to_real_verified_release_and_supports_the_following_update`
  - `CompatibleCoreUpdaterTest::test_explicit_recovery_validates_the_declared_distribution_before_preparing_the_real_update`
- Repetição dos cinco casos: **5 testes/51 asserções aprovadas**, zero falhas ou erros (`output/core-quota-composer-retry.xml`). Todas as falhas observadas na execução completa ficaram resolvidas nesta repetição. Não foi repetida a suite inteira após remover a restrição; mantêm-se os relatórios das duas execuções, sem substituir o resultado original por um suposto resultado verde.

## Validação para publicação — 12/12/2026

A publicação da tag foi pedida pelo utilizador após a preparação acima. Foram criados seis hosts novos em `output/core382-host-*`, com `tools/prepare-test-host.php`, dependências privadas e instalação do Core por Composer real. Os testes usam as fontes centrais da candidata. Nenhuma dependência dos sites originais foi alterada.

Executada em cada host a suite completa com `CMS_CORE_TEST_APP`, `CMS_COMPOSER_BINARY` e `--no-coverage --fail-on-warning --fail-on-notice --fail-on-deprecation --log-junit`. As bases MariaDB 11.4.8 são descartáveis, em loopback na porta 33382, com nomes `cms_core_test_382_*`; os testes de restauro também exigem o prefixo reservado.

| PHP | Laravel do host | Base | Testes | Asserções | Resultado |
| --- | --- | --- | ---: | ---: | --- |
| 8.3.36 | 13.43.0 | SQLite | 399 | 2088 | Aprovado |
| 8.4.27 | 13.46.0 | SQLite | 399 | 2088 | Aprovado |
| 8.5.12 | 13.46.0 | SQLite | 399 | 2088 | Aprovado |
| 8.3.36 | 13.43.0 | MariaDB 11.4.8 | 399 | 2088 | Aprovado |
| 8.4.27 | 13.46.0 | MariaDB 11.4.8 | 399 | 2088 | Aprovado |
| 8.5.12 | 13.46.0 | MariaDB 11.4.8 | 399 | 2088 | Aprovado |

Total: **2394 testes e 12528 asserções**, sem erros, falhas ou omissões. Os seis XML e logs estão em `output/core382-{83,84,85}{sqlite,mysql}.{xml,log}`. Estes resultados completos substituem a limitação de execução do Composer descrita no ensaio inicial, cujo relatório foi conservado.

### Consumidores e passagem de versão

As cópias privadas em `output/core382-sites` foram derivadas dos fixtures sintéticos já existentes, excluindo ambientes, bases SQLite, storage, caches e sessões. Têm ambiente e APP_KEY próprios. Só o Core foi atualizado por Composer; Laravel e plugins conservaram as suas versões.

| Cópia | Laravel | Clientes | Imobiliário | Validação |
| --- | --- | --- | --- | --- |
| MaxiHome | 13.36.0 | 1.8.0 | 0.72.1 | 745 testes, 743 aprovados, 7456 asserções, duas falhas de referência reproduzidas; HTTP e interface aprovados |
| CG Limpezas | 13.36.0 | 1.7.0 | 0.21.0 | Suite completa: 143 testes, 740 asserções, zero falhas/erros, 12 omissões |
| CPL Limpezas | 13.40.0 | Não instalado | Não instalado | Quota, cabeçalho e login: 14 testes / 72 asserções |
| Varajão | 13.43.0 | 1.7.1 | Não instalado | Quota, cabeçalho e login: 14 testes / 73 asserções |
| MaxiHome, combinação histórica | 13.36.0 | 1.8.0 | 0.64.0 | Quota, cabeçalho e login: 14 testes / 75 asserções |

As 12 omissões da CG pertencem aos testes opcionais do instalador/conversão SQLite–MySQL, como no fixture de referência; não são apresentadas como executadas. A matriz do Core com MariaDB foi executada sem omissões. As verificações adicionais dos consumidores usaram os ficheiros `BackupStorageQuotaTest.php`, `AdminHeaderTest.php` e o smoke de login, permissões, CSRF e rotas dos plugins.

A suite completa da MaxiHome **não ficou verde**. As duas falhas foram reproduzidas individualmente na mesma cópia com a distribuição anterior `v3.8.1`, arquivada do Git, e novamente após reinstalar a 3.8.2 por Composer real, sem alterar testes, plugins ou assets:

- `DeploymentPackageBuilderTest::test_reconhece_se_os_assets_compilados_estao_atualizados`: o fallback de build compara datas de modificação; os ficheiros copiados/reinstalados são mais recentes do que o manifesto compilado conservado no fixture. O mesmo resultado ocorre com o Core anterior. Não é uma falha de integridade dos assets servidos, que responderam HTTP 200 e foram inspecionados.
- `BundledRuntimeTest::test_plugins_instalados_correspondem_aos_snapshots_versionados`: o fixture declara snapshot Imobiliário 0.72.0, mas tem 0.72.1 instalado. A divergência antecede esta alteração do Core e permanece igual nas duas versões; não foi corrigida através de alteração artificial de versões ou hashes.

Evidência em `output/core382-sites/maxihome-reference-3.8.{1,2}.{log,xml}` e `reference-confirmed.json`. Os restantes 743 testes passaram. Não se apresentam estas duas verificações como aprovadas nem se altera o Starter original para fazer passar os testes. Não foram observadas falhas novas na candidata; a cópia terminou com o Core 3.8.2 reinstalado.

Nas cópias MaxiHome e CG foi ensaiada a passagem real **3.8.1 → 3.8.2**, com migrations e dados sintéticos existentes: IDs, passwords, roles, 2FA, opções, ficheiros privados de teste, versões dos plugins, credenciais cifradas dos destinos e registos técnicos preservados. Os respetivos logs terminam com `UPGRADE_PRESERVED_IDS_PASSWORD_ROLES_2FA_OPTIONS_MEDIA_PLUGINS_BACKUP_CREDENTIALS`.

O painel de atualizações e o painel de plugins foram abertos por HTTP nas duas cópias. A suite completa do Core também executou os testes de instalação/transações Composer reais, integridade inválida, conflitos e reposição após falha. Não foi feita uma instalação da candidata num alojamento nem um envio FTP de atualização de produção.

### Interface, transporte e integridade

- Edge sem interface, nas duas cópias principais: página pública, bloqueio do visitante no admin, login normal, recusa por CSRF, painéis administrativos e rotas disponíveis dos plugins aprovados. Gravação de `20,000` GB e atualização da ocupação realizadas pelo formulário com CSRF real; assets administrativos responderam HTTP 200.
- Inspeção das capturas desktop 1440 × 1000 e móvel 390 × 844 nas duas cópias: uma única ajuda no cabeçalho junto de «Ver site», painel legível e sem overflow horizontal da página. Foram também injetadas as regras antigas de posicionamento fixo do balão para verificar a precedência do template. Abrir a ajuda e fechar com Escape aprovados. Resultados e capturas em `output/core382-sites/browser-results.json` e `*-desktop.png` / `*-mobile.png`.
- FTP real em loopback, com servidor sintético `ftp-srv` e implementação MLSD de teste: contagem de ficheiros/subpastas, envio com encaixe exato na quota, bloqueio do envio seguinte e eliminação com nova medição aprovados. Log `output/core382-ftp-check.log`. A extensão FTP do PHP foi efetivamente usada; não é um teste contra uma conta de alojamento externo.
- Google Drive: listagem paginada, subpastas, autenticação e upload cobertos pelos testes HTTP simulados do módulo. Nenhuma conta Google real, quota global da conta ou fornecedor de produção foi certificado por estes ensaios.
- Manifesto: 408 ficheiros, `valid: true` na origem, na cópia exportada Windows e no arquivo Git canónico gerado por `git -c core.autocrlf=false archive` da árvore preparada. A verificação é repetida sobre o commit final antes da tag. CSS/JavaScript compiláveis não mudaram; esta correção de posição é entregue pelo template e foi verificada com os assets anteriores.
- HEAD, estado Git e hashes de Composer/manifest de build dos quatro sites originais foram conferidos e mantiveram-se iguais. Não foram lidos nem copiados ambientes ou dados privados dos originais; apenas fixtures sintéticos foram usados. Os servidores temporários do ensaio foram encerrados.

Publicação em Git e resultado observado do CI são confirmados no relatório final da sessão. Publicar a tag não instala a versão em produção. Permanecem os limites explícitos dos fornecedores externos e das combinações não ensaiadas; não se extrapolam estes resultados para outros Cores ou alojamentos.
