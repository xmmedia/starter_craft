# SEO redirects through the Craft MCP

`SeoModule` adds four tools to Craft's MCP server for the SEO plugin's redirects, so an
agent can manage them the way an editor does under SEO → Redirects in the CP.

| Tool | Does |
|------|------|
| `seo_redirects_list` | Lists redirects in the order they're checked. Filters by `search` (in `uri` or `to`, ignoring case) and `siteId` (that site's plus the all-sites ones). Paged like Craft's own lists: `limit` (default 100, max 500), `offset`, and `nextOffset` in the result, null on the last page |
| `seo_redirects_create` | Adds a redirect: `uri`, `to`, `type` (`301`, the default, or `302`) and `siteId` (null for all sites) |
| `seo_redirects_update` | Changes a redirect, found by `id` or its current `uri`. The new values go in `attributes`; only those given change |
| `seo_redirects_delete` | Deletes a redirect, found by `id` or `uri`. There's no soft delete, so it can't be undone |

The code is `modules/seomodule/mcp/Redirects.php`, registered by
`SeoModule::registerMcpTools()` through Craft's `Mcp::EVENT_REGISTER_CAPABILITY_TYPES`.

## Where it applies

- Redirects are rows in the plugin's `seo_redirects` table, not project config. The local
  stdio server only changes the local database: nothing is committed or deployed
- So the tools are mainly useful on staging & production, through Craft's HTTP MCP server,
  which is off in the starter (see **Craft MCP on staging & production** in `AGENTS.md`)

## Access

- Gated on the plugin's own `manageRedirects` permission (admins always have it). Without
  it the tools aren't listed, and calling one directly fails with "Tool not found"
- On the HTTP server, `seo_redirects_list` needs a read-only token; the others need write
- They're only registered while the SEO plugin is installed & enabled (`Seo::$i` is set)

## How redirects behave

These come from the plugin, not the tools, and are what to tell an agent or editor:

- A redirect only fires when the request would otherwise 404, so one from a live page does
  nothing
- The first match wins, checking the all-sites redirects and the current site's together,
  by `order`. A new redirect goes to the end for its site, with `order` set to that site's
  count, as the CP does. So an all-sites redirect and a site's own can share an `order`,
  and which is checked first is then undefined. Reorder by dragging in the CP; there's no
  tool for it
- `uri` is a path without the domain, or a regex whose groups `to` can use as `$1`, `$2`.
  `to` is a path on the site or a full URL
- `uri` matches case-sensitively, so `Old-Page` and `old-page` are different redirects

## What the tools add

- The plugin only checks for a duplicate `uri` (per site) when adding a redirect. The update
  tool checks too, so an update can't create one
- Looking a redirect up by `uri` fails when more than one has it (an all-sites one and a
  site's own): the error lists each match's `id` & `siteId` to use instead
- `siteId` and `type` are checked before saving; the plugin saves whatever it's given

## When changing it

- The tools call the plugin's internals: `Seo::$i->redirects` (`RedirectsService`, whose
  `save()` returns the ID, an error message or an array of errors) and `RedirectRecord`.
  Check them after updating the SEO plugin
- Follow Craft's own tools in `vendor/craftcms/cms/src/mcp/capabilities/` (`Plugins.php`,
  `Sites.php`): `#[McpTool]` names & annotations, `#[RequiresPermission]`, errors as
  `ToolCallException`, and `@return` array shapes, which become the output schema
- After a change, `ddev craft clear-caches/all` and restart the MCP server
- The local site is Craft Solo, which has one user and no permissions, so testing the
  permission check means switching to Team for a while: take a `ddev snapshot`, run
  `craft project-config/set system.edition team`, add a non-admin user, and grant
  `manageRedirects` to the Team group (`user_permissions_group_set`). Restore the snapshot
  and revert `project.yaml` & the new `config/project/users/groups/` file afterwards
