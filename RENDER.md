# FieldSphere on Render Free

Use a single Docker web service with a dedicated MySQL-compatible TiDB Cloud Starter database. The local SQLite database and .env stay on your machine.

## First deployment

1. In TiDB Cloud, select the cluster and open SQL Editor. Create a separate empty database with `CREATE DATABASE fieldsphere;`. Use a database account with permission to migrate and read/write that database. Copy the public MySQL connection details from Connect. Use the full username including the cluster prefix. If IP filtering is enabled, allow the Render region's outbound ranges.
2. Run `php artisan key:generate --show` locally. Save the entire generated value privately. Keep the same key across deploys. This command leaves .env unchanged.
3. Once these files are on GitHub, open Render and choose **New → Blueprint**. Connect the unolo-backend repository, select **develop**, and use the root render.yaml. Confirm a single Free web service before applying.
4. Fill in the five prompts below. Use raw values without surrounding quotes. Keep passwords and keys out of Git and chat.

| Setting | Value |
| --- | --- |
| APP_KEY | Full generated key including base64 prefix |
| DB_HOST | Public TiDB hostname only |
| DB_DATABASE | fieldsphere |
| DB_USERNAME | Full TiDB SQL username |
| DB_PASSWORD | TiDB SQL password |

Port 4000 and the Debian TLS CA bundle are configured in render.yaml. Change the port if Connect specifies a different one. The app uses Render's public URL automatically. For a custom domain set APP_URL to its HTTPS origin.

## Check deployment

Startup runs pending migrations before starting Apache. It never runs demo seeders. Review migrations before pushing to the connected branch and back up existing data. A failed deployment can still leave schema changes in TiDB.

Use the actual service URL from Render.

```sh
curl -i https://YOUR-SERVICE.onrender.com/api/v1/health
curl -i https://YOUR-SERVICE.onrender.com/
```

Expect HTTP 200 and {"status":"ok"} from the API. The root also returns the FieldSphere name. A 503 from the API means the database query failed. For startup failures check Render logs, credentials, database permissions, network rules and TLS settings. Keep certificate verification enabled.

## Free plan limits

Use disposable uploads only. Local files, sessions and cache can disappear on sleep, restart or redeploy. Use durable private object storage before accepting real receipts, photos or proofs. This Blueprint runs no scheduler. Daily reports and scheduled push delivery need a separate scheduler. The service can take time to wake after inactivity.

See [Render Free](https://render.com/docs/free), [Blueprints](https://render.com/docs/blueprint-spec) and [TiDB Starter limits](https://docs.pingcap.com/tidbcloud/serverless-limitations/).
