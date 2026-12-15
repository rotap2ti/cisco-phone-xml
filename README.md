# Cisco IP Phone XML Provisioner (plugin WordPress)

Plugin para cadastrar telefones IP Cisco e **gerar automaticamente os arquivos XML de configuração** que cada aparelho precisa para ligar, registrar no seu servidor de telefonia (Asterisk, FreePBX, CUCM etc.) e funcionar.

Versão 1.1.0 · Requer WordPress 5.8+ e PHP 7.4+ · Escrito para ser usado por quem está começando: leia primeiro as seções 1 a 3 e depois siga o roteiro da seção 4.

---

## Sumário

1. [Conceitos básicos (leia primeiro)](#1-conceitos-básicos-leia-primeiro)
2. [Instalação](#2-instalação)
3. [Antes de começar: o que você precisa ter em mãos](#3-antes-de-começar-o-que-você-precisa-ter-em-mãos)
4. [Roteiro rápido: do zero ao primeiro telefone funcionando](#4-roteiro-rápido-do-zero-ao-primeiro-telefone-funcionando)
5. [Guia de cada aba](#5-guia-de-cada-aba)
   - [5.1 Dispositivos](#51-dispositivos)
   - [5.2 Novo dispositivo / Editar dispositivo](#52-novo-dispositivo--editar-dispositivo)
   - [5.3 Modelos](#53-modelos)
   - [5.4 Dialplan](#54-dialplan)
   - [5.5 Configurações](#55-configurações)
   - [5.6 Importar / Exportar](#56-importar--exportar)
   - [5.7 Logs](#57-logs)
   - [5.8 Ajuda](#58-ajuda)
6. [Como apontar o telefone para o plugin](#6-como-apontar-o-telefone-para-o-plugin)
7. [Exemplos prontos](#7-exemplos-prontos)
8. [Segurança](#8-segurança)
9. [Solução de problemas](#9-solução-de-problemas)
10. [Perguntas frequentes](#10-perguntas-frequentes)
11. [Glossário](#11-glossário)
12. [Limitações conhecidas](#12-limitações-conhecidas)
13. [Desinstalação](#13-desinstalação)

---

## 1. Conceitos básicos (leia primeiro)

**O que o plugin faz.** Um telefone IP Cisco, quando liga, pergunta a um servidor: *"qual é a minha configuração?"*. O servidor responde com um arquivo XML contendo ramal, senha, endereço da central, fuso horário, idioma etc. Este plugin é esse servidor: você cadastra o telefone no painel e ele monta o XML certo para aquele modelo.

**Os 4 "modos" de configuração.** Cada modelo Cisco entende um ou mais jeitos de receber a configuração. No cadastro você escolhe o modo:

| Modo | Para que serve | Arquivo gerado (nome padrão) |
|------|----------------|------------------------------|
| **SCCP** | Aparelhos ligados ao Cisco Unified CM com protocolo SCCP | `SEP001B2A3C4D5E.cnf.xml` |
| **SIP** | Aparelhos com firmware SIP "estilo CUCM" (Asterisk/FreePBX/CUCM) | `SEP001B2A3C4D5E.cnf.xml` |
| **MPP** | Firmware *Multiplataforma* das séries 6800, 7800, 8800, 9800 e DECT | `001b2a3c4d5e.xml` |
| **SPA** | Linha SPA300 e SPA500 | `spa001b2a3c4d5e.xml` |

> **Como saber qual usar?** O plugin só oferece os modos que o modelo suporta. Se o seu 8845 foi convertido para o firmware "Multiplataforma" (3PCC), use **MPP**. Se ele fala com um Cisco CUCM, use **SIP**. Em dúvida, pergunte a quem instalou o firmware: é a pergunta mais importante do projeto.

**Como o telefone busca o arquivo.** Existem dois caminhos:

* **HTTP/HTTPS** — o telefone baixa direto do WordPress. É o caminho dos modelos **MPP** e **SPA** (e de firmwares recentes 7800/8800).
* **TFTP** — o telefone baixa de um servidor TFTP. É o caminho dos modelos antigos (**7900, 6900, 8900, 9900, 3900**). O WordPress não é um servidor TFTP; por isso o plugin pode **gravar os arquivos numa pasta** que o seu servidor TFTP já serve (veja *Publicar em disco*).

**MAC.** É o "número de série de rede" do telefone, 12 caracteres (ex.: `00:1B:2A:3C:4D:5E`). Está numa etiqueta atrás do aparelho e no menu *Configurações → Status*. O nome do arquivo XML é construído a partir dele, por isso o MAC precisa estar **exato**.

---

## 2. Instalação

**Pelo painel do WordPress (mais simples):**

1. Entre em **Plugins → Adicionar novo → Enviar plugin**.
2. Escolha o arquivo `cisco-phone-xml.zip` e clique em **Instalar agora**.
3. Clique em **Ativar**.
4. No menu lateral aparece **Cisco Phones** (ícone de telefone).

**Por FTP/SSH:** copie a pasta `cisco-phone-xml` para `wp-content/plugins/` e ative em **Plugins**.

Ao ativar, o plugin cria duas tabelas no banco (dispositivos e logs) e registra o endereço `https://seu-site/cisco-provision/`.

> Se, depois de ativar, o endereço `/cisco-provision/...` der "página não encontrada", vá em **Configurações → Links permanentes** do WordPress e clique em **Salvar alterações** (sem mudar nada). Isso reatualiza as regras de endereços.

---

## 3. Antes de começar: o que você precisa ter em mãos

Anote estas informações; você vai usá-las nas configurações:

- [ ] **Endereço do servidor SIP** (IP ou nome, ex.: `192.168.1.10` ou `pbx.empresa.com.br`) e a **porta** (normalmente 5060).
- [ ] **Ramal, usuário de autenticação e senha** de cada telefone (criados na sua central).
- [ ] **MAC** de cada telefone.
- [ ] **Modelo** de cada telefone (está na etiqueta: ex. *CP-8845*) e o **tipo de firmware** (SCCP, SIP, MPP ou SPA).
- [ ] Se houver telefones antigos: o **caminho da pasta do servidor TFTP** (ex.: `/srv/tftp`).
- [ ] Seu site em **HTTPS** (recomendado).

---

## 4. Roteiro rápido: do zero ao primeiro telefone funcionando

Siga na ordem. Cada passo detalhado está na seção 5.

1. **Configurações** → preencha *Servidor SIP* e *Porta*. Confira o fuso e o idioma. Em *Segurança*, clique em **Gerar novo** no *Token* e salve. Guarde o endereço que aparece na aba **Dispositivos** ("URL de provisionamento HTTP").
2. **Dialplan** → clique numa predefinição (ex.: *Brasil*), clique em **Salvar dialplan** e teste alguns números.
3. **Novo dispositivo** → informe o MAC, digite o modelo no campo de busca, escolha o modo, preencha o ramal e a senha, salve.
4. **Dispositivos** → clique em **Ver XML** no aparelho recém-criado e confira se aparece "XML bem formado".
5. **No telefone** → configure a URL de provisionamento (seção 6) e reinicie o aparelho.
6. **Logs** → confirme que o MAC apareceu pedindo o arquivo com status `200`.

---

## 5. Guia de cada aba

### 5.1 Dispositivos

É a tela principal: lista todos os telefones cadastrados.

**O que você vê**

| Coluna | O que é |
|--------|---------|
| MAC | Identificação do telefone |
| Nome | Nome dado por você (clique nele para editar) e o local abaixo |
| Modelo | Modelo e série. A etiqueta **legado** indica aparelho antigo, com formato de configuração menos previsível |
| Modo | SCCP / SIP / MPP / SPA |
| Ramais | Ramais cadastrados no aparelho |
| Arquivo | Nome exato do XML que o telefone vai pedir |
| Último acesso | Quando e de qual IP o telefone buscou o arquivo pela última vez |

**Como editar um telefone já cadastrado**

1. Na linha do telefone, clique no botão azul **Editar** (ou no nome do telefone).
2. Altere o que precisar e clique em **Salvar dispositivo**.

> **Dica sobre senhas:** por segurança, o campo *Senha* nunca vem preenchido. **Deixar em branco mantém a senha atual**; só digite algo para trocá-la.

**Outras ações na linha**

- **Ver XML** — mostra o XML que o telefone receberá e avisa se ele está bem formado.
- **Baixar** — baixa o arquivo `.xml`.
- **Desativar / Ativar** — um aparelho desativado deixa de receber o XML (o endereço responde "não encontrado"). Útil para suspender sem apagar.
- **Excluir** — apaga o cadastro (pede confirmação).

**Filtros e busca.** Use a caixa de busca (MAC, nome, ramal, local, modelo), os filtros de série/modo/ativo e clique nos títulos das colunas para ordenar.

**Ações em massa.** Marque várias linhas, escolha uma ação (*Ativar, Desativar, Publicar em disco, Excluir*) e clique em **Aplicar**.

### 5.2 Novo dispositivo / Editar dispositivo

A mesma tela serve para cadastrar e para editar (o título da aba muda para **Editar dispositivo** quando você abre um telefone existente).

**Campos**

- **Endereço MAC \*** — aceita com `:`, `-`, `.` ou sem separador. O plugin converte sozinho. Precisa ter 12 dígitos hexadecimais (0-9 e A-F).
- **Nome / identificação** — livre (ex.: *Recepção*). Aparece na lista e no diretório.
- **Modelo \*** — **campo de busca**: comece a digitar (`88`, `7960`, `SPA50`) e escolha na lista que aparece. Também aceita `Cisco 8845` ou `CP-8845`. Um ✔ verde confirma que o modelo foi reconhecido; ✖ vermelho = não encontrado. Se o seu modelo não existe, clique em *Cadastre o modelo na aba Modelos*.
- **Modo / firmware \*** — lista apenas o que aquele modelo suporta (muda sozinha quando você troca o modelo).
- **Local** — livre (ex.: *Filial Centro, 2º andar*).
- **Firmware (load)** — opcional. Nome da imagem de firmware (ex.: `sip8845.14-3-1-0001-1`). Vazio = usa o padrão do modelo definido em *Configurações*. Só é usado nos modos SCCP/SIP.
- **Ativo** — desmarque para suspender a entrega do XML.

**Linhas / ramais**

Cada linha é um ramal do telefone.

| Campo | Significado |
|-------|-------------|
| Ramal \* | Número/usuário SIP (ex.: `1001`) |
| Nome exibido | Texto que aparece na tela e no identificador de chamadas |
| Rótulo | Texto curto ao lado da tecla de linha |
| Usuário auth | Usuário de autenticação, se for diferente do ramal. Vazio = igual ao ramal |
| Senha | Senha SIP do ramal |
| Proxy (opc.) | Servidor desta linha, se for diferente do padrão |
| Porta | Porta desta linha. 0/vazio = porta padrão das Configurações |
| Comp. | Marque se for linha compartilhada entre vários telefones |

Use **+ Adicionar linha** e o ✕ para remover. O contador `(2 de 5)` mostra o limite do modelo. Ultrapassar o limite gera erro ao salvar.

**Teclas programáveis (discagem rápida / BLF)** — para as teclas livres do aparelho:

- *Discagem rápida:* a tecla disca o número.
- *BLF:* além de discar, mostra se o ramal está livre ou ocupado.

Elas valem nos modos **MPP/SPA** (ocupam as teclas de linha que sobram). Em SCCP/SIP viram só um comentário informativo no XML.

**Avançado — parâmetros extras**

- Modos **MPP/SPA:** uma linha por parâmetro, no formato `Nome_Do_Parametro=valor`. Exemplo: `Ring_Tone_1_=2`. Linhas começando com `#` são ignoradas.
- Modos **SCCP/SIP:** um trecho de XML válido que será colocado no final de `<device>`. Exemplo: `<sshUserId>admin</sshUserId>`. O plugin recusa XML mal formado e diz onde está o erro.

### 5.3 Modelos

Aqui fica o **catálogo de modelos**. Já vêm 74 modelos de fábrica (séries 9800, 8800, 7800, 6800, DECT, 7900, 6900, 8900, 9900, 3900, SPA300 e SPA500). Você pode:

**Cadastrar um modelo novo** (por exemplo, um aparelho que não está na lista)

1. Clique em **+ Novo modelo**.
2. Preencha:
   - *Fabricante* (padrão Cisco).
   - *Modelo* — como está escrito no aparelho, sem "Cisco" e sem "CP-" (ex.: `8865`). 2 a 20 caracteres, só letras, números, ponto, hífen e `_`. **Não pode ser alterado depois.**
   - *Série* — só serve para agrupar (ex.: `8800`).
   - *Modos suportados* — marque ao menos um. O primeiro marcado vira o padrão no cadastro de dispositivos.
   - *Máximo de linhas* — de 1 a 64.
   - *Recursos* — vídeo, Wi-Fi, DECT, formato legado (apenas informativos).
3. **Salvar modelo.** Ele já aparece na busca do cadastro de dispositivos.

**Ajustar um modelo de fábrica** — clique em **Editar** na linha dele, mude (por exemplo) o número de linhas ou os modos, e salve. Ele passa a mostrar a origem **Ajustado**. Para desfazer, clique em **Restaurar padrão**.

**Excluir um modelo personalizado** — só é possível se **nenhum** dispositivo o estiver usando (a coluna *Em uso* mostra a quantidade; clique no número para ver quais). Modelos de fábrica não podem ser excluídos, só ajustados/restaurados.

A caixa **Filtrar a lista** procura por série, modelo ou modo.

> Cadastrar um modelo só diz ao plugin *quais modos e limites usar*. O XML gerado segue o mesmo formato do modo escolhido (SEP ou flat-profile). Um aparelho de formato muito diferente pode precisar de **parâmetros extras** no dispositivo.

### 5.4 Dialplan

O **plano de discagem** ensina o telefone a reconhecer quando o número digitado está completo e discar automaticamente, sem o usuário apertar "Discar". Sem dialplan, o telefone espera alguns segundos após o último dígito.

**Esta aba gera dois resultados ao mesmo tempo:**

- `dialplan.xml` — usado por telefones **SCCP/SIP** (o `SEP...cnf.xml` aponta para ele).
- `Dial_Plan` — parâmetro dentro do XML dos telefones **MPP/SPA**.

**Como escrever um padrão**

| Símbolo | Significado | Exemplo | Casa com |
|---------|-------------|---------|----------|
| `0-9` `*` `#` | a tecla exata | `190` | 190 |
| `X` | qualquer um dígito | `XXXX` | 1001, 2345 |
| `[2-9]` | um dígito da faixa | `[2-9]XXXXXXX` | 33221100 |
| `[135]` | um dos dígitos listados | `[135]XX` | 100, 355 |
| `.` | repete o item anterior (zero ou mais vezes) | `0X.` | 0 + qualquer quantidade de dígitos |

**Colunas da tabela de regras**

- **Ativa** — desmarque para ignorar a regra sem apagar.
- **Padrão** — conforme a tabela acima. Caracteres inválidos ou colchetes sem par geram erro ao salvar.
- **Timeout** — segundos de espera após o último dígito. `0` = disca imediatamente (ideal para emergência 190/192/193). Vazio = usa o **timeout padrão**.
- **Reescrever** — prefixo acrescentado antes de discar (ex.: regra `XXXX` + reescrita `9` disca `9` + número). Só vale para SCCP/SIP.
- **Usuário** — `Phone` (número comum) ou `IP` (chamada por IP). Na dúvida, `Phone`.
- **Descrição** — anotação sua.
- **▲ ▼ ✕** — subir, descer e remover. **A primeira regra que casar vale**, então coloque as mais específicas antes das genéricas.

**Passo a passo**

1. (Opcional) Clique numa **Predefinição** para começar de um modelo pronto. Ela só preenche o formulário; **nada é salvo** até você clicar em *Salvar dialplan*.
   - *Brasil* — emergência, fixo/celular locais, DDD, ramais 3-4 dígitos.
   - *Somente ramais internos* — 3 a 5 dígitos.
   - *Brasil com prefixo 0* — saída externa com `0`.
   - *Aberto* — qualquer sequência de dígitos (usa o timeout).
2. Ajuste, adicione ou reordene as regras.
3. Use **Testar um número**: digite, por exemplo, `1001` e veja qual regra casa, o timeout e o que será discado. O teste usa o que está no formulário agora, mesmo sem salvar.
4. Clique em **Salvar dialplan**.
5. Confira em **Resultado salvo** o `dialplan.xml` e a string `Dial_Plan`.
6. Se usa TFTP, clique em **Gravar dialplan.xml no diretório TFTP** (ou ative a publicação automática nas Configurações).

**Opção "Gravar X como x":** firmwares SCCP/SIP antigos esperam o curinga em minúsculo. Se um aparelho ignorar o plano, tente desmarcar. No MPP/SPA o plugin sempre usa `x` minúsculo.

> Se você já tinha um plano de discagem de uma versão anterior do plugin, ele é importado automaticamente na primeira abertura desta aba.

### 5.5 Configurações

Valem para **todos** os telefones. Os grupos:

**Servidor SIP / PBX**
- *Servidor SIP* — **obrigatório**. IP ou nome da central.
- *Porta SIP* — normalmente 5060.
- *Transporte* — UDP (padrão), TCP ou TLS (TLS só em MPP/SPA).
- *Servidor backup / Outbound proxy* — opcionais.
- *Expiração do registro* — em segundos (3600 é comum).
- *Número do correio de voz* — ex.: `*97`.
- *Servidor NTP* — de onde o telefone pega a hora (`pool.ntp.br`).

**Localização**
- *Fuso (SCCP/SIP)* — nome Windows. Brasília: `E. South America Standard Time`.
- *Fuso (MPP/SPA)* — formato `GMT-03:00`.
- *Formato de data* — `D/M/Y` = dia/mês/ano.
- *Idioma / código / locale de rede* — ex.: `portuguese_brazil`, `pt_BR`, `Brazil` (define os tons de discagem).

**Telefone**
- *Senha admin (MPP/SPA)* e *Senha do telefone (SCCP/SIP)* — acesso ao menu/web do aparelho.
- *Acesso web*, *Acesso ao menu Settings*, *VLAN de voz*, *Codec preferido*, *DTMF*.

**Firmware**
- *Servidor de firmware/TFTP* — vazio = usa o servidor SIP.
- *Firmware padrão por modelo* — uma linha por modelo: `8845=sip8845.14-3-1-0001-1`.
- *Upgrade_Rule (MPP)*, *Resync periódico* e *Parâmetros globais MPP/SPA* (uma linha `Nome=valor` aplicada a todos; os do dispositivo têm prioridade).

**Arquivos e diretório**
- *Nome do arquivo SCCP/SIP, MPP e SPA* — use `{MAC}` (maiúsculo) e `{mac}` (minúsculo). **Se mudar, a regra no telefone tem que ser igual.**
- *Diretório* — liga/desliga o `directory.xml`, uma lista de ramais que o telefone mostra no botão de diretório.

**Publicação em disco (TFTP)**
- *Diretório TFTP* — caminho absoluto, ex.: `/srv/tftp`. O usuário do PHP precisa ter permissão de escrita.
- *Publicação automática* — grava/atualiza/apaga o arquivo sempre que você salva ou exclui um dispositivo.

**Segurança do endpoint HTTP**
- *Endpoint HTTP* — liga/desliga a entrega por HTTP.
- *Token na URL* — "senha" que vira parte do endereço. Use **Gerar novo** para criar um token aleatório. Trocar o token invalida o endereço antigo.
- *IPs/redes permitidos* — um por linha, aceita CIDR (ex.: `10.0.0.0/8`). Vazio = qualquer origem.
- *Confiar em X-Forwarded-For* — marque só se o WordPress está atrás de um proxy reverso confiável.
- *Registrar acessos* e *Retenção dos logs*.

### 5.6 Importar / Exportar

**Importar CSV (cadastro em massa)**

1. Clique em **Baixar planilha modelo**, abra no Excel/LibreOffice e preencha uma linha por telefone.
2. Salve como **CSV** (UTF-8).
3. Em **Importar dispositivos**, escolha o arquivo e clique em **Importar**.
4. Marque *Atualizar dispositivos já existentes* se quiser que um MAC já cadastrado seja atualizado (senão ele é ignorado).

Colunas obrigatórias: `mac`, `modelo`. Opcionais: `modo`, `nome`, `local`, `firmware`, `ativo` (1/0) e, para cada linha N, `ramal_N`, `display_N`, `usuario_auth_N`, `senha_N`, `rotulo_N`. O separador (`;`, `,` ou TAB) é detectado automaticamente.

Linhas com erro são puladas e listadas no resultado com o número da linha do arquivo; as demais são importadas.

**Exportar** — *Exportar dispositivos* gera o CSV completo (**contém senhas**: guarde com cuidado). *Catálogo de modelos* gera Fabricante;Série;Modelo.

**Publicar em disco (TFTP)** — grava todos os XMLs ativos, o `dialplan.xml` e o `SEPDefault.cnf.xml` no diretório TFTP. Mostra se a pasta está gravável.

### 5.7 Logs

Registra cada pedido de arquivo feito por um telefone: data, IP, arquivo, MAC, status e *user-agent*.

| Status | Significado |
|--------|-------------|
| 200 | Entregue com sucesso |
| 403 | Bloqueado: token errado ou IP não permitido |
| 404 | Arquivo/dispositivo não existe, está desativado, ou o nome pedido não corresponde ao modo cadastrado |
| 405 | Método HTTP não permitido (só GET/HEAD) |

Se um **MAC desconhecido** pedir um arquivo, aparece o link **Cadastrar**, que abre o formulário já com o MAC preenchido. Use **Só erros** para filtrar problemas e **Limpar logs** para esvaziar.

### 5.8 Ajuda

Resumo de bolso dentro do painel: como apontar os telefones, o que fazer com parâmetros extras e avisos importantes.

---

## 6. Como apontar o telefone para o plugin

O endereço-base aparece na aba **Dispositivos**. Ele tem a forma:

```
https://seu-site.com.br/cisco-provision/SEU_TOKEN/
```

(sem token configurado, fica `https://seu-site.com.br/cisco-provision/`.)

### 6.1 Telefones MPP e SPA (via HTTP)

Na página web do telefone (**Admin Login → Advanced → Voice → Provisioning**) coloque em **Profile Rule**:

```
https://seu-site.com.br/cisco-provision/SEU_TOKEN/$MA.xml
```

- `$MA` é substituído pelo MAC **minúsculo, sem separadores** → combina com o nome padrão `{mac}.xml`.
- Para **SPA**, use `spa$MA.xml`.
- Se alterou o padrão de nome em *Configurações*, a regra deve seguir exatamente o mesmo padrão.
- Também dá para entregar o endereço por **DHCP opção 66**.
- Depois, reinicie o telefone ou use *Resync*.

### 6.2 Telefones SCCP/SIP legados (via TFTP)

1. Em *Configurações*, defina o **Diretório TFTP** (a pasta que o seu servidor TFTP serve).
2. Publique: automaticamente (opção *Publicação automática*) ou manualmente (*Importar / Exportar → Publicar*).
3. O telefone precisa saber o IP do servidor TFTP: **DHCP opção 150** (Cisco) ou **66**.
4. Reinicie o telefone. Ele pede `SEP<MAC>.cnf.xml`, depois `dialplan.xml`.

---

## 7. Exemplos prontos

### CSV de importação

```csv
mac;modelo;modo;nome;local;firmware;ativo;ramal_1;display_1;usuario_auth_1;senha_1;rotulo_1;ramal_2;display_2;usuario_auth_2;senha_2;rotulo_2
00:1B:2A:3C:4D:5E;8845;mpp;Recepção;Matriz;;1;1001;Recepção;;S3nh@Forte;1001;;;;;
00:1B:2A:3C:4D:5F;7962G;sip;Financeiro;Matriz;SIP42.9-4-2SR3-1S;1;2001;Financeiro;2001auth;Outr@Senha;2001;2002;Diretoria;;Mais1Senha;2002
```

### Parâmetros extras (MPP/SPA)

```
Ring_Tone_1_=2
Text_Logo=Minha Empresa
```

### Parâmetro extra (SCCP/SIP) — XML válido

```xml
<sshUserId>admin</sshUserId>
```

### Regras de dialplan (Brasil)

| Padrão | Timeout | Descrição |
|--------|---------|-----------|
| `190` | 0 | Polícia (disca na hora) |
| `[2-9]XXXXXXX` | padrão | Fixo local |
| `0XX[2-9]XXXXXXX` | padrão | DDD + fixo |
| `XXXX` | padrão | Ramal de 4 dígitos |

---

## 8. Segurança

Os arquivos XML contêm **senhas SIP em texto puro** (limitação do próprio formato Cisco). Para reduzir riscos:

1. Use **HTTPS** no site.
2. Configure um **token** longo (botão *Gerar novo*).
3. Preencha **IPs permitidos** com a rede dos telefones.
4. Proteja o servidor TFTP para aceitar apenas a rede de voz.
5. Guarde os CSVs exportados com cuidado e apague-os depois de usar.
6. Use senhas SIP diferentes por ramal.
7. Controle o painel com as capacidades `cpx_manage_cisco_phones` e `cpx_manage_cisco_phone_settings` (detalhes abaixo).

### Acesso por função de usuário

O plugin registra duas capacidades próprias, disponíveis para plugins de gestão de papéis como o **Role Access Manager Plugin**:

- `cpx_manage_cisco_phones` — permite abrir e usar as telas do Cisco Phones.
- `cpx_manage_cisco_phone_settings` — permite abrir **Configurações**, salvar alterações e gerar um novo token.

Na ativação ou atualização, ambas são atribuídas à função **Administrador** para manter o acesso existente. Para dar acesso a outro papel pelo RAMP, conceda `cpx_manage_cisco_phones`. Deixe `cpx_manage_cisco_phone_settings` somente para quem pode alterar as configurações administrativas do provisionamento. Assim, o papel pode administrar dispositivos sem receber `manage_options` nem acesso geral às configurações do WordPress.

---

## 9. Solução de problemas

| Sintoma | Causa provável | O que fazer |
|---------|----------------|-------------|
| Telefone não pega configuração | URL errada | Confira o *Profile Rule*/DHCP; veja a aba **Logs** se o MAC chegou |
| Log mostra **404** | MAC errado, dispositivo desativado ou nome do arquivo diferente do cadastrado | Em **Dispositivos**, compare a coluna *Arquivo* com o pedido do log |
| Log mostra **403** | Token errado ou IP bloqueado | Confira o token na URL e *IPs permitidos* |
| `/cisco-provision/...` retorna página do tema | Regras de links desatualizadas | **Configurações → Links permanentes → Salvar** |
| Telefone registra mas não liga | Dialplan sem regra para o número | Aba **Dialplan → Testar um número** |
| "MAC inválido" | Faltam dígitos ou há letras fora de 0-9/A-F | Copie o MAC da etiqueta |
| "não suporta o modo…" | Modo incompatível com o modelo | Escolha outro modo ou ajuste o modelo em **Modelos** |
| "suporta no máximo N linha(s)" | Mais ramais do que linhas | Remova linhas ou ajuste o limite em **Modelos** |
| "XML extra inválido" | Fragmento mal fechado | Corrija a tag indicada na mensagem |
| Telefone TFTP não encontra o arquivo | Arquivo não foi publicado ou pasta errada | **Importar/Exportar → Publicar**; confirme o *Diretório TFTP* |
| "diretório não tem permissão de escrita" | O PHP não escreve na pasta | `chown`/`chmod` da pasta para o usuário do PHP (ex.: `www-data`) |
| Telefone ignora o dialplan.xml | Curinga em maiúsculo/minúsculo | Alterne *Gravar X como x* na aba Dialplan |
| Senha sumiu ao editar | Normal: o campo vem vazio | Em branco mantém a atual |

---

## 10. Perguntas frequentes

**Posso editar um telefone depois de cadastrar?** Sim: aba **Dispositivos → Editar**. As mudanças valem na próxima vez que o telefone buscar o arquivo (reinicie ou faça *Resync*). Com TFTP e publicação automática, o arquivo em disco é atualizado ao salvar.

**Meu modelo não está na lista.** Cadastre em **Modelos → + Novo modelo**.

**Posso trocar o modo de um telefone?** Sim, desde que o modelo suporte o modo. Lembre que o nome do arquivo também muda.

**Posso ter modelos diferentes no mesmo CSV?** Sim, cada linha tem o seu `modelo` e `modo`.

**O que acontece se eu desativar um telefone?** Ele recebe 404 ao pedir o arquivo e, com publicação automática, o arquivo é removido do disco.

**Mudei o token e os telefones pararam.** Esperado: atualize a URL em cada telefone ou use o token anterior.

---

## 11. Glossário

- **MAC** — endereço físico do telefone na rede.
- **SIP** — protocolo de voz sobre IP mais usado.
- **SCCP** — protocolo proprietário Cisco ("Skinny").
- **MPP (Multiplatform)** — firmware Cisco que fala SIP padrão e é configurado por `<flat-profile>`.
- **CUCM** — Cisco Unified Communications Manager, central telefônica da Cisco.
- **PBX / Central** — o servidor que conecta as chamadas (Asterisk, FreePBX etc.).
- **Ramal** — número interno do telefone.
- **Provisionamento** — entregar ao telefone a configuração dele.
- **TFTP** — protocolo simples de transferência de arquivos, usado por telefones antigos.
- **DHCP opção 66/150** — avisa ao telefone, na hora que ele pega IP, onde buscar a configuração.
- **BLF** — luz que indica se outro ramal está livre ou ocupado.
- **Dialplan** — regras que definem quando o número digitado está completo.
- **Token** — trecho secreto na URL que só quem conhece consegue acessar.
- **CIDR** — forma de escrever uma rede de IPs (ex.: `10.0.0.0/8`).

---

## 12. Limitações conhecidas

- **Modelos legados** (7902G, 7905G, 7910, 7912G, 7920) usam um formato de configuração antigo no firmware original. O XML é gerado em *melhor esforço* e deve ser validado no aparelho.
- Nomes de parâmetros MPP/SPA e campos do SEP variam entre versões de firmware. **Teste um aparelho de cada família** antes de implantar em massa.
- No modo **SCCP** as linhas vêm do CUCM; no XML elas aparecem apenas como referência.
- Telefones sem suporte a HTTP precisam de TFTP externo (o plugin só grava os arquivos na pasta).
- A sintaxe do dialplan e o curinga (`x`/`X`) podem se comportar de forma ligeiramente diferente entre firmwares; use o botão de alternância na aba Dialplan e valide em campo.
- O Wi-Fi dos modelos sem fio (8821, 7921G, 7925G etc.) não é configurado pelo plugin; use *parâmetros extras*.

---

## 13. Desinstalação

Ao **desativar**, nada é apagado. Ao **excluir** o plugin, os dados (dispositivos, senhas, logs, modelos, dialplan, configurações) são **mantidos por segurança**. Para apagar tudo, adicione ao `wp-config.php` **antes** de excluir o plugin:

```php
define( 'CPX_REMOVE_DATA', true );
```

---

## Estrutura de arquivos

```
cisco-phone-xml/
├── cisco-phone-xml.php          # arquivo principal
├── uninstall.php
├── includes/
│   ├── class-cpx-models.php     # catálogo de modelos (fábrica + personalizados)
│   ├── class-cpx-dialplan.php   # regras, testador, dialplan.xml e Dial_Plan
│   ├── class-cpx-xml-sep.php    # gerador SEP<MAC>.cnf.xml (SCCP/SIP)
│   ├── class-cpx-xml-mpp.php    # gerador flat-profile (MPP/SPA)
│   ├── class-cpx-xml-builder.php# nomes de arquivo, diretório, validação
│   ├── class-cpx-endpoint.php   # URL pública /cisco-provision/
│   ├── class-cpx-publisher.php  # gravação em disco (TFTP)
│   ├── class-cpx-csv.php        # importar/exportar
│   ├── class-cpx-db.php         # tabelas e consultas
│   ├── class-cpx-settings.php   # configurações
│   ├── class-cpx-util.php
│   └── class-cpx-admin.php      # painel
├── admin/views/                 # telas (dispositivos, edit, models, dialplan…)
└── assets/                      # admin.js e admin.css
```
