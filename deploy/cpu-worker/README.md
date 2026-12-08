# Remote CPU image worker
Use a dedicated Linux x86-64 VPS with Docker Compose v2, at least 8 GB RAM, and DNS pointing to its public IP. This is a separate worker deployment, not the application database. Do not run on the development laptop.
1. Configure DNS for image-worker.eveliax.com. Allow inbound TCP 80/443 and restrict SSH to trusted IPs.
2. In this directory create .env with permissions 600:
   WORKER_HOST=image-worker.eveliax.com
   WORKER_TOKEN=<output of openssl rand -hex 32>
   Never commit this file.
3. Run docker compose config --quiet, then docker compose up -d --build.
4. Check docker compose ps and curl --fail https://image-worker.eveliax.com/health.
5. In image-engines.php configure the HTTPS URL and the same token. Choose fixed hosting only after verifying actual hosting costs and absence of metered charges; set daily cap and enable. Run the authenticated image test.
6. For shutdown use docker compose down (does not delete volumes). Keep secrets private. Apply updates and verify backups separately.
No GPU provisioning or paid API calls are performed by this deployment. VPS, storage and traffic may incur charges. Build downloads model weights. Validate model licensing and actual memory consumption before customer use. Caddy requires ports 80/443 to be free; if the host already has a proxy, integrate with it instead. This deployment has not been tested on a live VPS.
