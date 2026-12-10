# Core 3.8.1 — retenção dos registos técnicos

`cms:logs:prune` aparece como **Limpeza de registos técnicos** em
`/admin/cronjobs` e é executado de hora a hora pelo cron principal existente.
Não exige uma segunda entrada no cPanel. Pode ser pausado ou reagendado pelas
permissões existentes do gestor de cronjobs.

A retenção predefinida é de dois dias (`CMS_CRON_LOG_RETENTION_DAYS=2`):

- `cms_backup_scheduler_heartbeats`: elimina sinais anteriores ao limite,
  preservando sempre o último sinal conhecido, mesmo com o cron parado.
- `cms_cron_runs`: elimina execuções concluídas (`success`/`failed`) cujo início
  e fim são anteriores ao limite. Conserva a última execução de cada tarefa,
  as execuções em curso e os registos sem fim confirmado.
- `cms_cron_heartbeats` já mantém um único registo e não necessita de limpeza.

O limite é estrito: registos exatamente na fronteira dos dois dias são mantidos.
O último estado de tarefas semanais/mensais pode ter mais de dois dias.
Cada execução elimina no máximo 20 000 registos por tabela, em lotes de 1000.
Uma acumulação antiga superior é reduzida progressivamente nas horas seguintes.

Valores vazios/null desativam a limpeza. Valores inválidos ou inferiores a um
dia recusam a operação sem eliminar dados. Tabelas ainda ausentes são ignoradas.
A limpeza não altera auditoria de utilizadores, auditoria dos backups, ficheiros
de backup, planos, filas ou dados de plugins. Os logs de atividade conservam a
política própria (`CMS_ACTIVITY_LOG_RETENTION_DAYS`, 90 dias por defeito).

## Atualização

A migration acrescenta um índice em `ran_at` dos sinais dos backups, conservando
IDs e todos os registos existentes. O índice ajuda as consultas de retenção;
a sua criação pode demorar em tabelas já grandes. A instalação desta versão
não executa imediatamente a eliminação: ela ocorre no próximo horário da tarefa.
Após atualizar, confirmar migrations e o sinal do cron principal no painel.
Não executar a limpeza nos dados originais como parte dos ensaios.

A ajuda no cabeçalho, junto a «Ver site», já pertence ao Core 3.8.0 e mantém-se
nesta versão. Não é introduzido um segundo botão ou um balão inferior.
Quem atualizar de uma versão anterior à 3.8.0 deve também recompilar os assets
do site, conforme as [instruções da ajuda e dos temas](core-3.8.0.md).

## Validação

Ensaios e relatórios em `output/core381-validation` na workspace de desenvolvimento.
Incluem retenção/fronteira, preservação do último sinal e estado, tarefas em curso,
auditoria, configuração inválida/desativada, lote limitado e repetível, registo no
agendador, tabelas ausentes e passagem da migration com dados existentes.
Os resultados e limites finais são registados no relatório dessa pasta.

- PHP 8.3.36 / 8.4.27 / 8.5.12 × SQLite / MariaDB 11.4: seis suites completas
  aprovadas, 389 testes / 2047 asserções por combinação. Os 25 testes específicos
  de retenção, cronjobs e auditoria também passaram em cada combinação.
- MaxiHome: 745 testes / 8688 asserções aprovados; CG Limpezas: 143 testes,
  740 asserções, incluindo 12 skips de referência. Cópias Laravel 13.36, com
  Clientes 1.8.0 / Realstate 0.72.0 na MaxiHome e Clientes 1.7.0 / Realstate
  0.21.0 na CG. Nenhuma combinação não ensaiada é certificada por estes resultados.
- Atualizações sintéticas 3.8.0 → 3.8.1 em ambas as cópias preservaram IDs,
  credenciais, roles, 2FA, media, opções, versões de plugins e registos técnicos.
- MaxiHome com a combinação local Clientes 1.8.0 / Realstate 0.64.0: passagem
  3.6.1 → 3.8.1, retenção, cabeçalho, login, permissões e rotas aprovados.
- MaxiHome candidata com Realstate 0.72.1: suite completa do plugin, 26 testes /
  169 asserções. CPL Limpezas (Laravel 13.40) e Varajão (Laravel 13.43): retenção,
  cabeçalho, login, CSRF, permissões e rotas aprovados.
- JavaScript: 13 testes aprovados. Integridade: 405 ficheiros, incluindo arquivos
  Git canónico LF e Windows. Lint PHP e `git diff --check` aprovados.
- CSS, JavaScript, layout e componente da ajuda são iguais aos da 3.8.0; não
  requerem novo build para essa passagem. Quem vem de versões anteriores deve
  compilar os assets. O build/manifest existente nas cópias foi verificado.
- Pré-visualização funcional: login normal, Dashboard, Backups e Cronjobs com
  respostas distintas; tarefa de limpeza presente e uma única ajuda no cabeçalho.
  Não foi feita uma nova inspeção visual por indisponibilidade da ferramenta de
  navegador; não há alterações de layout ou assets nesta correção.

Nenhuma limpeza foi executada nos dados originais ou em produção. A publicação
em Git e o resultado do CI são registados no relatório final; publicar não instala
a versão nos alojamentos.

### Preparação independente do CI

O primeiro CI parou antes dos testes PHP: os metadados do Packagist de
`PKSA-4hy6-m98j-dz9f` e `PKSA-8qx3-n5y5-vvnd` incluem alternativas sem limite
superior, que abrangem também versões identificadas como corrigidas pelo autor.
As fontes oficiais indicam [13.27 como corrigida no primeiro caso](https://github.com/laravel/framework/security/advisories/GHSA-5wcm-3v2w-8362)
e [11.44.1/12.1.1 no segundo](https://github.com/laravel/framework/security/advisories/GHSA-78fx-h6xr-vch4).

O template **exclusivo do host de testes** passa a exigir Laravel `^13.46`.
Contém apenas duas exceções identificadas, com justificação, aplicáveis ao
bloqueio de instalação (`audit.ignore`, `apply: block`); continuam visíveis no
`composer audit`. Não desativa a auditoria, o bloqueio global ou uma família
inteira de pacotes. Não muda o Composer nem o Laravel dos sites.

Prova com Composer real e repositório oficial: instalação nova resolveu
Laravel 13.46.0 com código 0; auditoria continuou a reportar precisamente os dois
IDs de metadados (código 1); a tentativa de resolver Laravel 13.36.0, abrangida por
outros avisos, continuou bloqueada (código 2). Resultados em `security-proof.json`.
