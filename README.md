# IT Unit Lab MCP

A free **Model Context Protocol** server with 23 deterministic calculation tools
for agents, written in PHP 8.4 and served over Streamable HTTP.

Hosted endpoint: **https://lab.it-unit.cl/mcp/**  
Website: **https://lab.it-unit.cl/**  
Prompting guides: **https://lab.it-unit.cl/guias/**

No authentication, no API key, and no LLM calls. The tools calculate and return
structured results; they do not store the submitted data.

## Registry and directories

- **Official MCP Registry**: [`cl.it-unit/itunit-lab-mcp`](https://registry.modelcontextprotocol.io/) — active, version 1.0.0.
- **MCP.directory**: submitted for review.
- **Awesome MCP Servers** (`mcpservers.org`): submitted for review.
- **Kiro Registry**: submitted for review.

The registry manifest is in [`server.json`](server.json). The server metadata
is published under the `cl.it-unit` namespace, verified with an HTTP proof file
at `https://it-unit.cl/.well-known/mcp-registry-auth`.

## Connect

```json
{
  "mcpServers": {
    "it-unit-lab": {
      "url": "https://lab.it-unit.cl/mcp/"
    }
  }
}
```

Use `"type": "http"` or `"transport": "streamable-http"` if your client requires
it. The server supports both the current `2026-07-28` lifecycle
(`server/discover`) and the `2025-11-25` handshake (`initialize` with
`Mcp-Session-Id`). There is also a second endpoint at
`https://it-unit.cl/mcp/`.

## Tools (23)

- `calcular_iva` — Chilean VAT (19% by default), add or extract
- `porcentaje_de`, `que_porcentaje_es`, `variacion_porcentual` — percentages
- `regla_de_tres` — rule of three
- `promedio_notas` — weighted average on the Chilean 1–7 scale
- `calcular_imc` — body mass index
- `calcular_calorias` — Mifflin–St Jeor BMR and maintenance
- `calcular_ritmo` — running pace and split projections
- `calcular_descuento`, `calcular_propina` — discounts and tips
- `calcular_horas` — worked time, lunch break and optional pay
- `convertir_temperatura` — Celsius, Fahrenheit, Kelvin
- `calcular_credito` — French amortisation loan simulator
- `calcular_interes_compuesto` — monthly contributions
- `calcular_edad`, `calcular_edad_mascota` — age calculations
- `convertir_romano` — integer ↔ Roman numerals
- `convertir_numero_a_letras` — Spanish number words
- `convertir_unidades` — length, mass, area, volume, speed, data, time
- `contar_palabras`, `convertir_texto` — text utilities
- `generar_contrasena` — local random password generator

Image conversion, QR generation, colour palettes, date arithmetic and the
prompting tools are available on the website, not yet as MCP tools. Health,
credit, pricing and age results are reference estimates, not professional advice.

## Run locally

Requirements: PHP 8.4 with the extensions used by the SDK (the server uses
`mbstring` and `openssl`), Composer 2, and write access to `sessions/`.

```bash
composer install --no-dev --optimize-autoloader
mkdir -p sessions
MCP_ALLOWED_HOSTS=localhost,127.0.0.1 \
MCP_ALLOWED_ORIGINS='*' \
php -S 127.0.0.1:8080 index.php
```

Then use `http://127.0.0.1:8080/`. Host and origin allowlists default to the
production domains when the environment variables are not set.

Production uses Apache + PHP-FPM. The included `.htaccess` sets
`DirectoryIndex index.php` and blocks direct access to `vendor/`, `src/` and
`sessions/`. The endpoint needs no rewrite except normal directory handling.

## Test with curl

Handshake era:

```bash
curl -s -D headers.txt http://127.0.0.1:8080/ \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  --data '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"curl","version":"1.0"}}}'

SID=$(grep -i '^mcp-session-id:' headers.txt | awk '{print $2}' | tr -d '\r')

curl -s http://127.0.0.1:8080/ \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H "Mcp-Session-Id: $SID" \
  -H 'MCP-Protocol-Version: 2025-11-25' \
  --data '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}'
```

Modern era:

```bash
curl -s http://127.0.0.1:8080/ \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H 'MCP-Protocol-Version: 2026-07-28' \
  -H 'Mcp-Method: server/discover' \
  --data '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}'
```

## Structure

- `index.php` — HTTP entry point, server discovery, CORS, DNS-rebinding
  protection and persistent session storage.
- `src/LabTools.php` — the 23 tool handlers with `#[McpTool]` attributes.
- `sessions/` — file-based MCP session store. Inputs and results are not stored
  here.
- `composer.json` / `composer.lock` — SDK and dependencies. `vendor/` is not
  committed.

Built by [IT Unit](https://it-unit.cl), a Chilean software team. The hosted
deployment is public; this repository publishes only the MCP server, not the
rest of the website.
