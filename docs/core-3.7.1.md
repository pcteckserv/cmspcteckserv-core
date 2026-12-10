# Core 3.7.1 — execução e espaço dos backups

Corrige o caso em que `QUEUE_CONNECTION=sync` fazia o backup instantâneo correr
no pedido web e o automático executar durante a transação do agendamento. Uma
operação longa podia perder a ligação MySQL, desfazer a reserva e repetir o mesmo
agendamento, além de atingir limites HTTP do alojamento.

## Comportamento

- Novos `CreateBackupJob` usam uma ligação assíncrona. Defaults `sync`, `null`,
  `deferred`, `background` ou `failover` são encaminhados para a ligação database.
  O cron processa essa mesma ligação. Não altera o `.env` nem os restantes jobs.
- Sem uma fila utilizável, o botão apresenta um erro controlado e não cria o ZIP.
  A reserva e colocação em fila do plano automático continuam numa transação
  curta; nenhuma compressão ou transferência corre nessa transação.
- **Apenas remoto** conserva o ZIP temporário durante a transferência e remove-o
  depois, incluindo quando o envio falha. Não cria uma cópia local de reserva.
- **Local + remoto** conserva a cópia local após falha do envio. As cópias de
  falhas sem remoto são limitadas separadamente à contagem do plano (ou 3 sem
  contagem), respeitando também os dias, mantendo a mais recente. Não eliminam
  cópias com sucesso nem protegidas para dar lugar a uma falha nova.
- Uma gravação local incompleta é removida; o tamanho guardado é verificado.
  Pacotes de instalação em `storage/app/deploy` e `storage/app/private/deploy`
  ficam excluídos dos novos backups. ZIP de documentos/media continuam incluídos.
- **Sistema → Comandos Laravel** inclui **Limpar cache da configuração**,
  correspondente a `php artisan config:clear`, na allowlist existente, com
  autenticação, permissão e CSRF. Não aceita comandos de shell arbitrários.

## Atualização e operação

Compatibilidade: PHP 8.3–8.5, Laravel 13, mesma linha Core 3. Não há migration de
dados nesta versão. Instalar pelo atualizador e conservar a entrada cPanel
`* * * * *` que chama `artisan schedule:run`. Confirmar a tarefa Processar tarefas
pendentes ativa. Instalações com workers próprios devem processar também a fila
database quando o default não é assíncrono, ou configurar database/redis como
default e conservar um único sistema de processamento.

No NV13, o equivalente CLI ao novo botão é:

```bash
cd /home/maxihome/app
/opt/alt/php84/usr/bin/php artisan config:clear
```

O botão executa Artisan no PHP do pedido atual; não fixa o caminho do NV13 nos
outros alojamentos. Limpar a cache faz os próximos pedidos relerem a configuração.

Backups grandes continuam a exigir espaço temporário, mesmo em Apenas remoto.
Não é possível garantir uma redução específica dos 5,69 GB sem inventariar o
conteúdo desse site. Os novos filtros retiram apenas artefactos conhecidos.
Ficheiros antigos, cópias protegidas e ZIP sem registo não são apagados pela
atualização. Rever as cópias válidas e a quota antes de reativar planos pausados.
Para não conservar ZIP locais nos backups automáticos, selecionar **Guardar →
Apenas remoto** no plano e guardar a configuração. A escolha no formulário
instantâneo não altera o plano automático; esta atualização conserva os modos
que o administrador já tinha configurado.
Processos mortos pelo alojamento podem deixar temporários; a limpeza automática
de ficheiros desconhecidos ou de processos antigos não faz parte deste patch.

## Validação de desenvolvimento — 10/12/2026

- Regressões reproduzidas no arquivo Git da versão 3.7.0: backup manual e
  automático não persistiam jobs em database com default sync; Apenas remoto
  conservava uma cópia local após falha.
- Core: 380 testes por perfil PHP 8.3/8.4/8.5 × SQLite/MariaDB. SQLite passou
  integralmente, com 1 986 asserções por perfil. Na primeira execução MariaDB,
  o teste novo de conteúdo não tinha a configuração do executável de dump usada
  pelos testes anteriores. Corrigido apenas o setup do ensaio e repetida a classe
  afetada nas três versões: 8 testes / 39 asserções aprovados; os restantes testes
  da suite completa não apresentaram falhas. Os relatórios conservam ambas as
  execuções, sem apresentar o primeiro resultado MariaDB como integralmente verde.
- JavaScript: 8 testes aprovados. Lint dos 10 PHP alterados e `git diff --check`
  aprovados. Integridade dos 401 ficheiros aprovada em Git canónico LF e Windows.
- MaxiHome: 745 testes / 8 626 asserções. CG Limpezas: 143 testes / 740 asserções,
  sem erros/falhas e com os 12 skips de instalação da referência anterior.
- Atualização 3.7.0 → 3.7.1 ensaiada nas duas cópias com dados sintéticos:
  IDs, hashes das palavras-passe, roles, 2FA, opções, media, versões dos plugins
  e credenciais cifradas dos destinos preservados. Sem nova migration de dados.
- Testes públicos/login/admin/updates/plugins e da fila/permissões em cópias de
  MaxiHome, CG Limpezas, CPL Limpezas e Varajão. A combinação Imobiliário 0.72.0
  conserva a leitura e o hash dos documentos cifrados anteriores.

Comandos: PHPUnit com `--no-coverage --fail-on-warning --fail-on-notice
--fail-on-deprecation`, `node --test tests/Js/*.test.mjs`,
`php tools/build-release-manifest.php 3.7.1` e
`php tools/verify-release.php . 3.7.1`. Hosts, XML, logs e matriz efetiva de
Laravel/Core/plugins ficam em `output/core371-validation`, fora do Git.
O resultado remoto do CI é confirmado separadamente antes da tag. Estes ensaios
não representam instalação em produção nem teste de upload no NAS do cliente.
