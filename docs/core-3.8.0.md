# Core 3.8.0 — ajuda e tema da administração

## Comportamento

A ajuda passa do balão inferior para um botão com ícone de auscultadores no
cabeçalho, entre «Ver site» e o seletor de tema. Reutiliza o painel e contactos
existentes. Fecha pelo botão, por Escape, ao clicar fora ou ao sair com o foco.

O seletor oferece Claro, Escuro e Sistema. A preferência fica no armazenamento
local do navegador (`cms-admin-theme`), sem alterar utilizadores, opções do site
ou a base de dados. Sistema acompanha as alterações do sistema operativo.
Sem acesso ao armazenamento, a escolha funciona durante a página atual.
O tema é aplicado antes dos assets para reduzir a mudança de cores ao abrir.
O site público e o login não recebem estes controlos nem esta preferência.

Disponível para os funcionários autenticados, incluindo o superadmin, sem
permissões novas. As permissões e ações do perfil mantêm os contratos existentes.
Não há migrations nem alterações aos plugins nesta versão.

## Atualização

Atualizar os ficheiros do Core pela instalação preparada e recompilar os assets
do consumidor (`npm run build`), pois mudam SCSS e JavaScript. Instalações com
overrides de `admin/layouts/app` ou `admin/partials/help-widget` devem reconciliá-los
com a fonte central. Não copiar o componente para o Starter. Preservar `.env`,
APP_KEY, dados, uploads e dependências próprias dos sites.

Os temas Bootstrap e as superfícies comuns do Core acompanham o seletor. CSS
específico de plugins com cores fixas pode exigir adaptação na sua própria fonte.

## Validação local

Relatórios locais em `output/core380-validation` na workspace de desenvolvimento.
Testes específicos: três testes HTTP (20 asserções) para controlos, escaping,
perfis e isolamento do login; cinco testes JavaScript para persistência, Sistema,
armazenamento indisponível e sincronização entre separadores. A suite JavaScript
completa tem 13 testes aprovados.

- PHP 8.3.36, 8.4.27 e 8.5.12 com SQLite: 383 testes / 2006 asserções em cada.
- PHP 8.4/8.5 com MariaDB 11.4: 383 testes / 2006 asserções em cada.
- PHP 8.3/MariaDB: 383 testes, com um erro de preparação Composer causado por
  bloqueio de uma pasta temporária pelo Windows. O caso de recuperação explícita
  passou na repetição isolada (1 teste / 10 asserções), sem alteração ao código.
  O relatório conserva a execução inicial com erro; não a apresenta como suite limpa.
- MaxiHome (Laravel 13.36, Clientes 1.8.0, Realstate 0.72.0): 745 testes / 8688
  asserções aprovados. Atualização sintética 3.7.1 → 3.8.0 preservou IDs,
  hashes de palavras-passe, roles, 2FA, opções, media, versões de plugins e
  credenciais cifradas de backup.
- CG Limpezas (Laravel 13.36, Clientes 1.7.0, Realstate 0.21.0): 143 testes,
  740 asserções, 12 skips de referência. Atualização sintética 3.7.1 → 3.8.0
  preservou IDs, hashes de palavras-passe, roles, 2FA, opções, media, versões
  de plugins e credenciais cifradas de backup.
- CPL Limpezas (Laravel 13.40) e Varajão (Laravel 13.43): testes do cabeçalho
  (3 / 20 por site), login, CSRF, permissões e rotas administrativas aprovados.
- Builds Vite aprovados nas cópias CG Limpezas, CPL Limpezas e Varajão, com
  dependências dos respetivos locks. O build da MaxiHome usa as dependências
  correspondentes ao seu lock. As fontes públicas do compilador exigiram rede.
- Integridade: 403 ficheiros válidos no diretório e em arquivos Windows e Git
  canónico LF. `git diff --check`, lint PHP e renderização Blade aprovados.

O relatório final regista também o build final da MaxiHome.
Nenhuma dependência, ambiente ou dado dos sites originais foi alterado.
A inspeção visual em desktop e móvel não foi executada por indisponibilidade da
ligação ao navegador. Em 10/12/2026, após comunicação deste limite, o utilizador
autorizou explicitamente o commit, a tag e o envio. Esta autorização permite a
publicação com esse limite registado; não constitui um teste visual aprovado.
A publicação Git não instala a versão em produção.
