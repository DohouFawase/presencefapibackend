# API load balancing

`nginx/api-load-balancer.conf` distributes traffic by least connections across two Laravel API workers on ports `8001` and `8002`. After repeated connection failures, Nginx temporarily stops sending traffic to the failed worker and tries the other worker for eligible upstream failures.

Install the configuration in Nginx's `conf.d` directory and reload Nginx. Run two Laravel API worker pools behind those addresses with the production PHP-FPM/web-server setup. Do not expose the worker ports publicly; expose Nginx instead. The `/up` path uses Laravel's health endpoint.

Set the Next.js server's `API_BASE_URL` to `http://127.0.0.1:8080/api` (or the internal Nginx address). Set Laravel's `TRUSTED_PROXIES` to the private proxy address or CIDR. Keep both Laravel workers on the same `APP_KEY`, `JWT_SECRET`, database, and cache store. The database cache is shared when every worker uses the same database; Redis can be selected with `CACHE_STORE=redis` when Redis is available.

The proxy does not enable Nginx's `non_idempotent` upstream retry option, so it will not replay attendance and other write requests automatically after an upstream failure.

Employee photos use the configured `EMPLOYEE_PHOTOS_DISK`. For multiple API instances, set it to an object store such as S3 or mount the same private shared filesystem on every instance; the default local disk is intended for a single instance.
