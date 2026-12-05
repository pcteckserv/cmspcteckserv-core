# Core 3.6.2 — destino depois do login

## Destino depois do login

Foi reproduzido o caso em que um pedido de visitante a
`/admin/realstate/assets/workspace.js` guarda esse endereço em `url.intended`.
Após autenticação e duplo fator, o Core 3.6.1 redirecionava para o JavaScript.

`CompleteAdminLogin` consome e valida o destino. Conserva páginas administrativas
existentes da mesma origem, com pesquisa, e rejeita assets, tipos de ficheiro,
rotas de recursos conhecidas, destinos externos, malformados ou inexistentes.
O destino alternativo é `admin.dashboard` (`/admin`). O contexto do pedido é
conservado ao identificar a rota, incluindo instalações numa subpasta.

A alteração cobre login sem duplo fator e conclusão do desafio com TOTP ou
recuperação, através do serviço já partilhado. Não altera validação de credenciais,
permissões, superadmin, confirmação do segundo fator ou auditoria. Sem migrations
ou dependências novas. Não modifica ambientes/vendors dos sites originais.

Ficheiros alterados: `src/Services/Auth/CompleteAdminLogin.php`,
`tests/Feature/TwoFactorAuthenticationTest.php`, `core-release.json` e este
`docs/core-3.6.2.md`.

## Reprodução e verificações locais

Host isolado preparado com `tools/prepare-test-host.php` em
`output/core-login-return-20261125/host`, com dependências próprias. Composer real
atualizou apenas o Core na cópia (primeiro 3.6.1 e depois candidato 3.6.2), sem
atualizar Laravel ou remover plugins de sites. Sem acesso a ambientes de clientes.

A regressão, executada com a classe `CompleteAdminLogin` do commit anterior,
falhou como esperado: recebeu `workspace.js?v=regression` em vez de `/admin`.
Após a correção, os testes de autenticação/avisos passaram: **29 testes e
237 assertions**, em PHP 8.4.27/SQLite, incluindo subpasta e destino válido.
JavaScript: **8 testes aprovados**. Lint dos dois PHP e `git diff --check` aprovados.
Manifesto regenerado para 394 ficheiros e verificado como válido para 3.6.2.

Comandos, desde o repositório Core, usando o PHP e o Composer locais:

```powershell
php tools/prepare-test-host.php D:/WEBSITES_NOVOS/output/core-login-return-20261125/host
php tools/build-release-manifest.php 3.6.2
php tools/verify-release.php . 3.6.2
php -l src/Services/Auth/CompleteAdminLogin.php
php -l tests/Feature/TwoFactorAuthenticationTest.php
node --test tests/Js/*.test.mjs
```

Para os testes PHP, `CMS_CORE_TEST_APP` aponta para o host isolado e
`CMS_COMPOSER_BINARY` para `D:/WEBSITES_NOVOS/.tools/composer.phar`:

```powershell
php D:/WEBSITES_NOVOS/output/core-login-return-20261125/host/vendor/phpunit/phpunit/phpunit -c phpunit.xml --no-coverage --fail-on-warning --fail-on-notice --fail-on-deprecation tests/Feature/TwoFactorAuthenticationTest.php tests/Feature/DashboardTwoFactorNoticeTest.php
php D:/WEBSITES_NOVOS/output/core-login-return-20261125/host/vendor/phpunit/phpunit/phpunit -c phpunit.xml --no-coverage --fail-on-warning --fail-on-notice --fail-on-deprecation
```

Suite completa aprovada: **356 testes, 1874 assertions**, sem warnings/notices/
depreciações, em 8 min 42 s. Host com Laravel **13.43.0**, PHPUnit **12.5.44** e
Core candidato **3.6.2**, instalado por Composer real numa pasta isolada.
O arquivo Git canónico foi criado a partir de uma árvore temporária, com
`git -c core.autocrlf=false archive`, sem criar commit/tag ou alterar o índice
normal. Extraído e verificado: manifesto válido, 394 ficheiros, sem diferenças.

Na cópia isolada da MaxiHome 1.56.0, com Laravel **13.36.0**, executados também
os três casos de destino de login com autoload de teste da fonte corrigida:
**3 testes e 55 assertions aprovados**. Sem instalar o Core no site original.
Comando, desde `output/maxihome-release-1.56.0`:

```powershell
php vendor/phpunit/phpunit/phpunit --bootstrap ../core-login-return-20261125/maxi-bootstrap.php D:/WEBSITES_NOVOS/cmspcteckserv-core/tests/Feature/TwoFactorAuthenticationTest.php --filter 'test_asset_guardado|test_destinos_nao_paginas|test_login_preserva_uma_pagina'
```

## Validação adicional de publicação — 05/12/2026

A correção foi mantida na fonte central, sem migrations, alterações de
credenciais/permissões, dependências novas ou mudanças de autenticação dos
clientes. Destinos administrativos válidos conservam a pesquisa; recursos,
URLs externas e destinos inválidos regressam a `/admin` após login normal,
TOTP ou recuperação. Os controlos de acesso continuam a ser aplicados pelas rotas.

### Matriz do Core

Foi preparado um host novo em `output/core362-validation/host`, com Composer
real e o lock do ensaio anterior: Laravel 13.43.0 e PHPUnit 12.5.44. Os perfis
usam cópias independentes das dependências; não usam vendors dos sites originais.
MariaDB 11.4.8 corre exclusivamente em loopback, porta privada, com bases
`cms_core_test_362_*` e dados sintéticos.

| PHP | SQLite | MariaDB |
| --- | --- | --- |
| 8.3.36 | 356 testes / 1874 asserções, aprovado | 356 testes / 1874 asserções, aprovado |
| 8.4.27 | 356 testes / 1874 asserções, aprovado | 356 testes / 1874 asserções, aprovado |
| 8.5.12 | 356 testes / 1874 asserções, aprovado | 356 testes / 1874 asserções, aprovado |

As execuções aprovadas usam `--no-coverage --fail-on-warning --fail-on-notice
--fail-on-deprecation`, sem testes ignorados no Core. O perfil 8.4/SQLite também foi repetido para conservar um relatório JUnit novo
nesta entrega.

As primeiras tentativas foram interrompidas durante a preparação/concorrência.
Uma tentativa com `COMPOSER_DISABLE_NETWORK=1` assinalou uma falha no ensaio de
distribuição Git local; não constitui uma execução aprovada. O mesmo teste passou isoladamente
com rede permitida (PHP 8.4, 1 teste aprovado). A matriz final usa Composer
real com `COMPOSER_DISABLE_NETWORK=0` e dois perfis em simultâneo. Os relatórios
JUnit e os scripts ficam privados em `output/core362-validation`.

### Sites e passagem de versão

Foram exportados os fontes Git de MaxiHome 1.59.0, CG Limpezas 0.1.1,
CPL Limpezas 1.2.3 e Varajão 0.1.1 para pastas isoladas. Não se copiaram
ambientes, contas ou dados reais. A CG usa o manifesto/lock da sua cópia privada
anteriormente validada: o manifesto Git ainda referencia caminhos de módulos
retirados. Isto não certifica igualdade com o vendor nem com a produção da CG.
Os caminhos de desenvolvimento e os pacotes da Varajão foram preparados a partir
do arquivo canónico do repositório central de plugins, commit
`d86951a819d625901727552c65865f7a80fec320`.

As versões Laravel e as versões/referências dos restantes pacotes nos locks
foram preservadas em todos os ensaios. A lista das combinações segue abaixo.
Não se certificam outras combinações nem instalações de produção.

Passaram nos quatro sites as verificações de página pública, login, visitante,
CSRF, painel, atualizações, catálogo de plugins e rotas dos módulos ativos no
ensaio. Os quatro casos de redirecionamento passaram em cada site: 4 testes /
57 asserções por site, incluindo o asset depois do segundo fator, destinos
externos, página válida com pesquisa e instalação em subpasta. Os manifestos dos
assets coincidem com os originais e todos os ficheiros referidos existem
(12 em MaxiHome, CG e CPL; 13 em Varajão). Não houve alterações de assets a compilar.

Na MaxiHome, a suite completa executou 745 testes: 744 aprovados e uma asserção
antiga que exigia literalmente `3.6.1` no painel, incompatível com instalar
`3.6.2`. O teste `tests/Feature/Admin/RealstateTest.php` passou a usar o leitor
público `ComposerInstalledPackageReader` para confirmar a versão instalada.
O caso corrigido passou no Core 3.6.1 e no 3.6.2: 1 teste / 65 asserções em cada
versão. Depois da correção, repetiu-se também a suite completa exigida pelo
AGENTS da MaxiHome: **745 testes e 8626 asserções aprovados**, sem erros,
falhas ou ignorados, com os mesmos controlos estritos de warnings/notices e
depreciações. O relatório JUnit final é `maxihome-full-final.xml`. A primeira
repetição dirigida coincidiu com a troca de dependências do ensaio e foi
descartada; os resultados finais foram obtidos após o Composer terminar.

A suite completa da CG terminou com 143 testes: 131 aprovados, 12 ignorados
pelos testes de instalação que exigem configuração adicional, 740 asserções e
zero erros/falhas. A preparação inicial sem APP_KEY sintética/Composer configurado
não foi uma execução aprovada; os resultados referem-se à configuração corrigida.
As suites completas de CPL e Varajão não foram repetidas; executaram-se as
verificações específicas acima, sem alterar os seus fontes.

Ensaiou-se também Core 3.6.1 → 3.6.2 por Composer real nas cópias da MaxiHome
e CG, com base persistente e dados sintéticos: migrations pendentes, ID e hash
da palavra-passe do funcionário, role de superadmin, segundo fator cifrado,
opções de identidade e ficheiro privado preservados, bem como as versões dos
plugins. A instalação limpa foi coberta pelos testes com bases novas.
Os testes do atualizador e a página `/admin/updates` também entram na validação;
não se executou uma atualização no painel de produção.

### Ficheiros, comandos e distribuição

Core: `src/Services/Auth/CompleteAdminLogin.php`,
`tests/Feature/TwoFactorAuthenticationTest.php`, `core-release.json` e este
`docs/core-3.6.2.md`. MaxiHome: apenas o teste
`tests/Feature/Admin/RealstateTest.php`. As alterações locais alheias ao pedido
foram preservadas, incluindo o Starter, o teste de navegador e a imagem da MaxiHome
e a remoção local do relatório no repositório de plugins.

Os scripts Node executam-se na raiz do workspace; PHPUnit nas pastas de ensaio
e os comandos `tools/` no repositório Core. O sexto perfil (8.4/SQLite) foi
executado diretamente com `CMS_CORE_TEST_APP` no host novo, Composer real e
`--log-junit output/core362-validation/core84sqlite.xml`.

Comandos adicionais usados (PHP local em `.tools/php84/php.exe`; os outros perfis
usam os runtimes isolados em `output/core352-validation/runtimes`):

```powershell
node output/core362-validation/run-matrix-final.cjs
node output/core362-validation/test-upgrade.cjs maxihome
node output/core362-validation/test-upgrade.cjs cglimpezas
node output/core362-validation/check-assets.cjs
node output/core362-validation/check-originals.cjs
php vendor/phpunit/phpunit/phpunit -c phpunit.xml --no-coverage --fail-on-warning --fail-on-notice --fail-on-deprecation
php vendor/phpunit/phpunit/phpunit -c phpunit.xml --filter test_catalogo_mostra_versoes_e_compatibilidade_de_todos_os_plugins
php tools/build-release-manifest.php 3.6.2
php tools/verify-release.php . 3.6.2
```

Lint de todos os PHP alterados, `git diff --check` e os oito testes JavaScript
passaram. O manifesto 3.6.2 foi verificado no host e nas quatro cópias dos sites: todos os
ficheiros incluídos são válidos. O arquivo Git final é validado antes da tag,
incluindo a exportação canónica com `core.autocrlf=false` e a habitual do Windows.
A publicação Git e a instalação online são passos distintos. Não se alteraram
`.env`, APP_KEY, dados, uploads, dependências ou regras de alojamento dos sites
originais. A atualização online ainda não foi observada/confirmada nesta entrega.
Não se criam tags de plugins nem se publicam as funcionalidades incompletas do
Starter; a correção é distribuída pela tag própria do Core 3.6.2.

### Combinações instaladas no ensaio

- host: `laravel/framework v13.43.0`, `pcteckserv/cms-core 3.6.2`.
- maxihome: `laravel/framework v13.36.0`, `pcteckserv/cms-agenda 0.21.1`, `pcteckserv/cms-ai 0.1.3`, `pcteckserv/cms-blog 0.5.1`, `pcteckserv/cms-contact-forms 2.2.0`, `pcteckserv/cms-core 3.6.2`, `pcteckserv/cms-customers 1.8.0`, `pcteckserv/cms-easypay 0.5.1`, `pcteckserv/cms-languages 0.1.1`, `pcteckserv/cms-moloni 0.6.2`, `pcteckserv/cms-paypal 0.3.1`, `pcteckserv/cms-realstate 0.64.0`, `pcteckserv/cms-shop 0.52.2`.
- cglimpezas: `laravel/framework v13.36.0`, `pcteckserv/cms-agenda 0.20.0`, `pcteckserv/cms-blog 0.5.1`, `pcteckserv/cms-contact-forms dev-main`, `pcteckserv/cms-core 3.6.2`, `pcteckserv/cms-customers 1.7.0`, `pcteckserv/cms-easypay 0.3.0`, `pcteckserv/cms-moloni 0.6.0`, `pcteckserv/cms-paypal 0.2.0`, `pcteckserv/cms-portfolio dev-main`, `pcteckserv/cms-realstate 0.21.0`, `pcteckserv/cms-shop 0.49.0`.
- cpllimpezas: `laravel/framework v13.40.0`, `pcteckserv/cms-contact-forms 2.1.0`, `pcteckserv/cms-core 3.6.2`.
- varajao: `laravel/framework v13.43.0`, `pcteckserv/cms-ai 0.1.3`, `pcteckserv/cms-contact-forms 2.3.0`, `pcteckserv/cms-core 3.6.2`, `pcteckserv/cms-customers 1.7.1`, `pcteckserv/cms-easypay 0.5.1`, `pcteckserv/cms-languages 0.1.1`, `pcteckserv/cms-moloni 0.6.2`, `pcteckserv/cms-product-customization 0.3.1`, `pcteckserv/cms-shop 0.52.3`.
