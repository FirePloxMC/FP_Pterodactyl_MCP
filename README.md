# FirePlox MCP

A [Blueprint](https://blueprint.zip) extension by [Voidem](https://github.com/VoidemLIVE) that lets Claude manage Pterodactyl game servers over MCP.

## Requirements

- Pterodactyl Panel 1.x
- Blueprint `beta-2026-08`
- Public HTTPS, for Claude web and desktop

## Install

Copy `fpmcp.blueprint` to the panel folder, then run:

```bash
cd /var/www/pterodactyl
sudo blueprint -install fpmcp
```

## Connect Claude

Copy the URL from **Admin > Extensions > FirePlox MCP** and create a client API key under **Account > API Credentials**.

Claude Code:

```bash
claude mcp add --transport http fireplox <url> --header "Authorization: Bearer <key>"
```

Claude web and desktop: add a custom connector with the URL, choose **API key** and enter the key, sent as **Authorization: Bearer**. If there is no API key option, add an `Authorization` request header with the value `Bearer <key>`.

Claude can read any file the API key's account can, including configs that contain passwords. Turn off `read_file` on the admin page if you don't want that.

## License

[MIT](LICENSE)
