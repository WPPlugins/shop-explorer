<?php
/**
 * "Connect an AI client" prompts, built on the server so client
 * instructions ship with PHP and the React tab only renders them.
 *
 * @since 3.26.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Admin;

use SHOPEXPLORER\MCP\Abilities\Registrar;
use SHOPEXPLORER\MCP\MCP;
use SHOPEXPLORER\MCP\Server\ToolCatalog;

defined( 'ABSPATH' ) || exit;

/**
 * Prompt templates for every client tab.
 *
 * @since 3.26.0
 */
class ConnectPrompts {

	/**
	 * Date the client instructions were last checked.
	 */
	const VERIFIED_ON = '2026-12-14';

	/**
	 * Client tabs in display order.
	 *
	 * @return array key => [label, summary]
	 */
	public static function clients() {
		return [
			'claude-code'    => [ 'Claude Code', __( 'One terminal command, then sign in from /mcp.', 'shop-explorer' ) ],
			'claude-desktop' => [ 'Claude Desktop', __( 'Custom connector with sign-in (needs a public HTTPS site), or the mcp-remote bridge for local sites.', 'shop-explorer' ) ],
			'claude-ai'      => [ 'Claude.ai connector', __( 'Custom connector with sign-in in claude.ai (needs a public HTTPS site).', 'shop-explorer' ) ],
			'codex'          => [ 'Codex (ChatGPT)', __( 'config.toml entry, then codex mcp login.', 'shop-explorer' ) ],
			'cursor'         => [ 'Cursor', __( 'User-level mcp.json entry with the URL only; Cursor asks you to sign in.', 'shop-explorer' ) ],
			'vscode'         => [ 'VS Code', __( 'mcp.json HTTP server; VS Code asks you to sign in.', 'shop-explorer' ) ],
			'other'          => [ __( 'Others', 'shop-explorer' ), __( 'Kiro, Antigravity, Windsurf, Gemini CLI, Cline, Zed or any other MCP client: a URL entry, or the mcp-remote bridge that works everywhere.', 'shop-explorer' ) ],
		];
	}

	/**
	 * Builds the prompt for a client. Prompts never contain a secret, a
	 * username or an Authorization header value.
	 *
	 * @param string $client     Client key.
	 * @param string $public_url Optional public base URL (https://…).
	 * @return string
	 */
	/**
	 * How to use a personal token with a client. Never contains the token:
	 * it refers to the SHOPEX_MCP_TOKEN variable (stored by the user in the OS
	 * keychain or a user environment variable) or to the client's own secret prompt.
	 *
	 * @param string $client Client key.
	 * @return string
	 */
	public static function token_setup( $client ) {
		$url    = self::url();
		$http   = 0 === strpos( $url, 'http://' );
		$labels = self::clients();
		$client = isset( $labels[ $client ] ) ? $client : 'other';
		$json   = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		$check  = '(check your client\'s docs if this differs)';

		$store = [
			'## 1. Store the token safely (once)',
			'Copy the token, then save it outside any chat, project file or command line:',
			'- Windows (PowerShell): `$t = Read-Host "Paste your Shop Explorer token"; [Environment]::SetEnvironmentVariable("SHOPEX_MCP_TOKEN", $t, "User")`, then close and reopen your terminal or app.',
			'- macOS: `security add-generic-password -a "$USER" -s shop-explorer-mcp -w` (it asks for the token), then add this line to ~/.zshrc: `export SHOPEX_MCP_TOKEN="$(security find-generic-password -a "$USER" -s shop-explorer-mcp -w)"`',
			'- Linux: `secret-tool store --label="Shop Explorer MCP" service shop-explorer-mcp` (it asks for the token), then add this line to ~/.bashrc or ~/.zshrc: `export SHOPEX_MCP_TOKEN="$(secret-tool lookup service shop-explorer-mcp)"`',
			'',
		];

		$lines = [];

		switch ( $client ) {
			case 'claude-code':
				$lines[] = 'Tip: Claude Code can sign in with the connector URL (see "Connect an AI client"), so it does not need a token.';
				$lines[] = '';
				$lines   = array_merge( $lines, $store );
				$lines[] = '## 2. Add Shop Explorer to Claude Code';
				$lines[] = 'Open a new terminal (so SHOPEX_MCP_TOKEN is loaded) and run:';
				$lines[] = '- macOS / Linux: `claude mcp add --scope user --transport http shop-explorer "' . $url . '" --header "Authorization: Bearer $SHOPEX_MCP_TOKEN"`';
				$lines[] = '- Windows PowerShell: `claude mcp add --scope user --transport http shop-explorer "' . $url . '" --header "Authorization: Bearer $env:SHOPEX_MCP_TOKEN"`';
				$lines[] = 'Your shell inserts the token, so your command history only shows the variable name. Claude Code keeps the value in its user config (~/.claude.json); never in a project.';
				break;

			case 'claude-desktop':
				$lines[] = 'Tip: on a public HTTPS site, use Settings → Connectors → Add custom connector with the connector URL and sign in; no token needed.';
				$lines[] = '';
				$lines[] = '## 1. Add Shop Explorer through mcp-remote (needs Node.js 20.18.1+)';
				$lines[] = 'Open Claude Desktop → Settings → Developer → Edit Config and MERGE this "shop-explorer" entry into "mcpServers":';
				$args = [ '-y', 'mcp-remote', $url, '--header', 'Authorization:Bearer ${SHOPEX_MCP_TOKEN}' ];
				if ( $http ) {
					$args[] = '--allow-http';
				}
				$lines[] = '```json';
				$lines[] = wp_json_encode(
					[
						'mcpServers' => [
							'shop-explorer' => [
								'command' => 'npx',
								'args'    => $args,
								'env'     => [ 'SHOPEX_MCP_TOKEN' => 'PASTE_YOUR_TOKEN_HERE' ],
							],
						],
					],
					$json
				);
				$lines[] = '```';
				$lines[] = 'Replace PASTE_YOUR_TOKEN_HERE with the token in the file itself (never in a chat). This config file is private to your user account; do not share it.';
				$lines[] = 'Keep "Authorization:Bearer ${SHOPEX_MCP_TOKEN}" without a space after the colon. Fully quit and reopen Claude Desktop.';
				$lines   = array_merge( $lines, self::bridge_fallback( array_slice( $args, 2 ), [ 'SHOPEX_MCP_TOKEN' => 'PASTE_YOUR_TOKEN_HERE' ] ) );
				break;

			case 'claude-ai':
				$lines[] = 'Claude.ai cannot use personal tokens. Add a custom connector with the connector URL and sign in instead (Settings → Connectors → Add custom connector). Your site must be public HTTPS.';
				break;

			case 'codex':
				$lines   = array_merge( $lines, $store );
				$lines[] = '## 2. Add Shop Explorer to Codex';
				$lines[] = 'MERGE this into ~/.codex/config.toml (user level) ' . $check . ':';
				$lines[] = '```toml';
				$lines[] = '[mcp_servers.shop-explorer]';
				$lines[] = 'url = "' . $url . '"';
				$lines[] = 'bearer_token_env_var = "SHOPEX_MCP_TOKEN"';
				$lines[] = '```';
				$lines[] = 'Restart Codex / the ChatGPT desktop app, then run `codex mcp list` or type /mcp.';
				break;

			case 'cursor':
				$lines   = array_merge( $lines, $store );
				$lines[] = '## 2. Add Shop Explorer to Cursor';
				$lines[] = 'MERGE this into your USER file ~/.cursor/mcp.json (never the project file .cursor/mcp.json, which can end up in Git) ' . $check . ':';
				$lines[] = '```json';
				$lines[] = wp_json_encode(
					[
						'mcpServers' => [
							'shop-explorer' => [
								'url'     => $url,
								'headers' => [ 'Authorization' => 'Bearer ${env:SHOPEX_MCP_TOKEN}' ],
							],
						],
					],
					$json
				);
				$lines[] = '```';
				$lines[] = 'Restart Cursor, then check Cursor Shop Explorer → MCP shows shop-explorer as enabled.';
				break;

			case 'vscode':
				$lines[] = '## 1. Add Shop Explorer to VS Code';
				$lines[] = 'Run "MCP: Open User Configuration" and MERGE this (the top-level key is "servers"):';
				$lines[] = '```json';
				$lines[] = wp_json_encode(
					[
						'inputs'  => [
							[
								'type'        => 'promptString',
								'id'          => 'shopex-token',
								'description' => 'Shop Explorer personal token',
								'password'    => true,
							],
						],
						'servers' => [
							'shop-explorer' => [
								'type'    => 'http',
								'url'     => $url,
								'headers' => [ 'Authorization' => 'Bearer ${input:shopex-token}' ],
							],
						],
					],
					$json
				);
				$lines[] = '```';
				$lines[] = '## 2. Paste the token when VS Code asks';
				$lines[] = 'When you start the server, VS Code asks for "Shop Explorer personal token". Paste it there: VS Code stores it securely, so it never appears in the file.';
				break;

			default:
				$lines   = array_merge( $lines, $store );
				$lines[] = '## 2. Add Shop Explorer to your client';
				$lines[] = '- URL: ' . $url;
				$lines[] = '- Header: `Authorization: Bearer <your token>`. Put the token only in the client\'s secret or environment-variable field, e.g. `Bearer ${env:SHOPEX_MCP_TOKEN}` (Kiro, Windsurf, Antigravity use "headers" with environment variables ' . $check . ').';
				$lines[] = '- Clients that only support stdio: `npx -y mcp-remote ' . $url . ' --header "Authorization:Bearer ${SHOPEX_MCP_TOKEN}"' . ( $http ? ' --allow-http' : '' ) . '`';
				$lines[] = '- MCP Inspector (testing): `npx @modelcontextprotocol/inspector --cli ' . $url . ' --transport http --header "Authorization: Bearer $SHOPEX_MCP_TOKEN" --method tools/list`';
				$bridge  = [ $url, '--header', 'Authorization:Bearer ${SHOPEX_MCP_TOKEN}' ];
				if ( $http ) {
					$bridge[] = '--allow-http';
				}
				$lines = array_merge( $lines, self::bridge_fallback( $bridge ) );
				break;
		}

		if ( 'claude-ai' !== $client ) {
			$lines[] = '';
			$lines[] = '## Check it works';
			$lines[] = 'Ask your AI client to list the Shop Explorer tools. 401 means the token is wrong, expired or revoked: create a new token, or extend it in Connected clients before it expires.';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Builds the connect prompt for a client (see the docblock above token_setup()).
	 *
	 * @param string $client     Client key.
	 * @param string $public_url Optional public base URL (https://…).
	 * @return string
	 */
	public static function build( $client, $public_url = '' ) {
		$url    = self::url( is_string( $public_url ) ? $public_url : '' );
		$http   = 0 === strpos( $url, 'http://' );
		$labels = self::clients();
		$client = isset( $labels[ $client ] ) ? $client : 'other';
		$label  = $labels[ $client ][0];

		$lines   = [];
		$lines[] = 'other' === $client
			? 'I want to add my WordPress site as an MCP server to the AI client or IDE I am using (for example Kiro, Antigravity, Windsurf, Gemini CLI, Cline, Zed or any other MCP client). Set it up globally, for all my projects.'
			: sprintf( 'I want to add my WordPress site as an MCP server to %s.', $label );
		$lines[] = '';
		$lines[] = '## Connection details';
		$lines[] = '- Server name: shop-explorer';
		$lines[] = '- Server URL (use exactly this, no trailing slash): ' . $url;
		$lines[] = '- Transport: Streamable HTTP (JSON responses, no SSE, no sessions)';
		$lines[] = '- Authentication: OAuth sign-in. When the client opens your WordPress site, log in and click Allow. Do not paste passwords or tokens into this chat.';
		$lines[] = '';
		$lines[] = '## Setup';
		$lines   = array_merge( $lines, self::setup( $client, $url, $http ) );

		$lines[] = '';
		$lines[] = '## If your client cannot sign in';
		$lines[] = '- Create a personal token in Shop Explorer → MCP → Personal token, then put it only in your client\'s secure secret field (VS Code input prompt, OS keychain, or a user-level environment variable you set yourself) as `Authorization: Bearer <YOUR_SHOPEX_MCP_TOKEN>`.';
		$lines[] = '- Never paste it into this chat, a project file or a command line.';

		$lines[] = '';
		$lines[] = '## Verify';
		$lines[] = '- After connecting, these tools should be listed: ' . implode( ', ', self::expected_tools() ) . '.';
		$lines[] = '- List the Shop Explorer tools you can use and show me a short summary of the store (read-only).';
		$lines[] = '- 401 = not signed in, or the sign-in expired or was revoked: reconnect. 403 "insufficient_scope" = this connection was not allowed that kind of change: reconnect and tick the extra access. 403 otherwise = the user is not a Shop Explorer admin, or the Origin/HTTPS check failed. 404 "mcp_disabled" = MCP is turned off in Shop Explorer → MCP.';

		return implode( "\n", $lines );
	}

	/**
	 * Client-specific setup instructions (URL only, OAuth sign-in).
	 *
	 * @param string $client Client key.
	 * @param string $url    Server URL.
	 * @param bool   $http   Plain HTTP URL (local site).
	 * @return string[]
	 */
	private static function setup( $client, $url, $http ) {
		$json  = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		$check = '(check your client\'s docs if this differs)';

		switch ( $client ) {
			case 'claude-code':
				return [
					'1. Run this in a terminal (it adds the server for all your projects):',
					'```',
					sprintf( 'claude mcp add --scope user --transport http shop-explorer "%s"', $url ),
					'```',
					'2. Start Claude Code, type /mcp, choose shop-explorer and follow the steps in your browser to log in to WordPress and click Allow.',
					'3. Run `claude mcp list` (or /mcp) and check that shop-explorer is connected.',
				];

			case 'claude-desktop':
				$args = [ '-y', 'mcp-remote', $url ];
				if ( $http ) {
					$args[] = '--allow-http';
				}
				$config = [
					'mcpServers' => [
						'shop-explorer' => [
							'command' => 'npx',
							'args'    => $args,
						],
					],
				];
				return array_merge( [
					'Recommended (public HTTPS site): this is done by a person in the Claude Desktop app.',
					'1. Open Settings (or Customize) → Connectors → Add custom connector.',
					'2. Name: Shop Explorer. Remote MCP server URL: ' . $url,
					'3. Click Add, then Connect, log in to WordPress and click Allow.',
					'Claude connects from Anthropic\'s cloud, so the site must be reachable on the public internet over HTTPS.',
					'',
					'Fallback for a local site or without custom connectors: the mcp-remote bridge (Node.js 20.18.1+). It runs the sign-in itself; no header is needed.',
					'Open Settings → Developer → Edit Config (claude_desktop_config.json) and MERGE this "shop-explorer" entry into "mcpServers" (do not replace other servers):',
					'```json',
					wp_json_encode( $config, $json ),
					'```',
					'Fully quit and reopen Claude Desktop; a browser window opens for sign-in.',
				], self::bridge_fallback( array_slice( $args, 2 ) ) );

			case 'claude-ai':
				return [
					'This is done by a person in the Claude web app (on Team/Enterprise plans an Owner adds it first under Organization settings → Connectors):',
					'1. Open claude.ai → Settings (or Customize) → Connectors → Add custom connector.',
					'2. Name: Shop Explorer',
					'3. Remote MCP server URL: ' . $url,
					'4. Leave the advanced OAuth fields empty and add no request headers.',
					'5. Click Add, then Connect: log in to WordPress and click Allow.',
					'Note: Claude connects from Anthropic\'s cloud, so the URL must be public HTTPS (a local site needs a tunnel).',
				];

			case 'codex':
				return [
					'1. MERGE this into ~/.codex/config.toml (do not replace other servers):',
					'```toml',
					'[mcp_servers.shop-explorer]',
					'url = "' . $url . '"',
					'```',
					'2. Sign in:',
					'```',
					'codex mcp login shop-explorer',
					'```',
					'   A browser opens: log in to WordPress and click Allow.',
					'3. Run `codex mcp list` or type /mcp in Codex to check the connection.',
				];

			case 'cursor':
				$config = [
					'mcpServers' => [
						'shop-explorer' => [
							'url' => $url,
						],
					],
				];
				return [
					'MERGE this into your user-level ~/.cursor/mcp.json (not a project file):',
					'```json',
					wp_json_encode( $config, $json ),
					'```',
					'Open Cursor Shop Explorer → MCP. The shop-explorer server asks you to log in: click it, log in to WordPress and click Allow. ' . $check,
				];

			case 'vscode':
				$config = [
					'servers' => [
						'shop-explorer' => [
							'type' => 'http',
							'url'  => $url,
						],
					],
				];
				return [
					'Run "MCP: Open User Configuration" (or "MCP: Add Server" → HTTP) and MERGE this into mcp.json (the top-level key is "servers"):',
					'```json',
					wp_json_encode( $config, $json ),
					'```',
					'Start the server; VS Code asks you to sign in. Log in to WordPress and click Allow. ' . $check,
				];

			default:
				$bridge_args = [ '-y', 'mcp-remote', $url ];
				if ( $http ) {
					$bridge_args[] = '--allow-http';
				}
				return array_merge( [
					'1. Find this client\'s USER-LEVEL (global) MCP config file, not a project file. Common locations ' . $check . ':',
					'   - Kiro: ~/.kiro/settings/mcp.json ("mcpServers")',
					'   - Antigravity: ~/.gemini/config/mcp_config.json (older builds: ~/.gemini/antigravity/mcp_config.json; check Agent panel → MCP Servers → Manage → View raw config to see which file your build opens)',
					'   - Windsurf: ~/.codeium/windsurf/mcp_config.json ("mcpServers")',
					'   - Gemini CLI: ~/.gemini/settings.json ("mcpServers")',
					'   - Cline: cline_mcp_settings.json (Cline → MCP Servers → Configure)',
					'   - Zed: settings.json ("context_servers")',
					'   - Any other client: its MCP settings screen or its user-level MCP JSON file.',
					'   MERGE the "shop-explorer" entry into the existing servers; do not replace other servers.',
					'',
					'2. Option A, recommended (REQUIRED for Antigravity): the mcp-remote bridge. It works in every MCP client that can start a command, needs Node.js 20.18.1+ (Node 18 crashes with `ReferenceError: File is not defined`), opens the browser for sign-in itself and needs no headers. If you can run terminal commands (especially on Windows or inside a GUI IDE, where `npx` often hangs), run `node -v` first and use the direct node + global mcp-remote setup from the section at the end right away. Otherwise use npx:',
					'```json',
					wp_json_encode(
						[
							'mcpServers' => [
								'shop-explorer' => [
									'command' => 'npx',
									'args'    => $bridge_args,
								],
							],
						],
						$json
					),
					'```',
					'   If the server does not start or the sign-in page never opens, use the fallback at the end of this setup.',
					'',
					'3. Option B: a direct URL entry, only if this client supports remote (Streamable HTTP) servers with OAuth sign-in (do NOT use it for Antigravity: its direct sign-in fails on 401 and opens the settings screen instead of the browser; use Option A). The field name for the URL differs per client:',
					'   - "url": "' . $url . '" (Kiro, Cursor-style clients, Cline with "type": "streamableHttp")',
					'   - "serverUrl": "' . $url . '" (Windsurf)',
					'   - "httpUrl": "' . $url . '" (Gemini CLI)',
					'   No headers. The client discovers the sign-in from the URL. If it fails, use Option A.',
					'',
					'4. Restart or reload the client (or its MCP servers). If a "Manage MCP servers" Refresh spinner stays stuck, fully restart the app instead of waiting. A browser opens: log in to WordPress and click Allow.',
					'',
					'Testing only: MCP Inspector, `npx @modelcontextprotocol/inspector`, choose Streamable HTTP, enter the URL and use the OAuth settings to sign in.',
				], self::bridge_fallback( array_slice( $bridge_args, 2 ) ) );
		}
	}

	/**
	 * Fallback for the mcp-remote bridge when the app cannot start npx (common
	 * on Windows, with nvm, or when the app was not opened from a terminal):
	 * then the bridge never starts and the sign-in page never opens. Uses
	 * node and a global install with full paths, never the npx cache, whose
	 * folder name changes and gets cleaned up.
	 *
	 * @param array $bridge_args Arguments after "mcp-remote" (URL, headers, flags).
	 * @param array $env         Optional env entries for the JSON example.
	 * @return string[]
	 */
	private static function bridge_fallback( array $bridge_args, array $env = [] ) {
		$entry = [
			'command' => 'C:\\Program Files\\nodejs\\node.exe',
			'args'    => array_merge( [ 'C:\\Program Files\\nodejs\\node_modules\\mcp-remote\\dist\\proxy.js' ], $bridge_args ),
		];
		if ( $env ) {
			$entry['env'] = $env;
		}

		return [
			'',
			'### If the server does not start, crashes or the sign-in page never opens',
			'Common causes: the app could not run npx (Windows, nvm, GUI apps), or the default `node -v` is older than 20.18.1 (mcp-remote then crashes with `ReferenceError: File is not defined`). Run a Node 20.18.1+ binary directly with a globally installed mcp-remote:',
			'1. Run `node -v`. If it is lower than 20.18.1 and you use nvm, either switch (`nvm use 20`) or find a Node 20.18.1+ folder (`nvm list`; for example %APPDATA%\\nvm\\v20.x on Windows or ~/.nvm/versions/node/v20.x/bin on macOS/Linux) and use that explicit path. Do not change the default Node of other projects.',
			'2. Install the bridge under that Node 20.18.1+ installation: if the default `node -v` is already 20.18.1+, run `npm install -g mcp-remote`. Otherwise on Windows nvm run `"<node20_dir>\\node.exe" "<node20_dir>\\node_modules\\npm\\bin\\npm-cli.js" install -g mcp-remote --prefix "<node20_dir>"` (on macOS/Linux use that version\'s npm with `--prefix`).',
			'3. Smoke test (1 second): run `"<node20_path>" "<node20_modules>/mcp-remote/dist/proxy.js"`. It must print `Usage: mcp-remote ...` and no `ReferenceError`.',
			'4. Replace the entry: "command" = the Node 20.18.1+ path, first "args" item = `<node20_modules>/mcp-remote/dist/proxy.js`, followed by the same arguments as before (without "-y" and "mcp-remote"). Use the system link `C:\\Program Files\\nodejs\\node.exe` only when `node -v` there is 20.18.1+; otherwise use the explicit Node 20.18.1+ path (a version folder is fine then). Windows example:',
			'```json',
			wp_json_encode( [ 'mcpServers' => [ 'shop-explorer' => $entry ] ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'```',
			'If you can run commands, do steps 1 to 4 yourself and fill in the real paths. Never use a path inside the npx cache (…/npm-cache/_npx/…): it changes on updates and is deleted when the cache is cleaned. Fully restart the app after the change; if a Refresh spinner in "Manage MCP servers" stays stuck, restart the app instead of waiting.',
		];
	}

	/**
	 * Connector URL, optionally on a public base URL.
	 *
	 * @param string $public_url Public base (https://…), or ''.
	 * @return string
	 */
	public static function url( $public_url = '' ) {
		$url = MCP::connector_url();

		if ( '' === $public_url ) {
			return $url;
		}

		$public = wp_parse_url( $public_url );
		$own    = wp_parse_url( home_url() );

		if ( empty( $public['host'] ) || 'https' !== ( isset( $public['scheme'] ) ? $public['scheme'] : '' ) ) {
			return $url;
		}

		$prefix = untrailingslashit( home_url() );
		$base   = 'https://' . $public['host'] . ( ! empty( $public['port'] ) ? ':' . $public['port'] : '' ) . ( isset( $own['path'] ) ? untrailingslashit( $own['path'] ) : '' );

		return 0 === strpos( $url, $prefix ) ? $base . substr( $url, strlen( $prefix ) ) : $url;
	}

	/**
	 * Tools that should be listed for this site's edition and policies.
	 *
	 * @return string[]
	 */
	public static function expected_tools() {
		$tools = [];
		foreach ( Registrar::handlers() as $name => $handler ) {
			if ( $handler->is_enabled() ) {
				$tools[] = ToolCatalog::tool_name( $name );
			}
		}
		sort( $tools );
		return $tools;
	}
}
