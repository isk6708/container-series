# Todo Lab: Laravel + nginx + MySQL, from laptop to Rancher

A small multi-user todo app (register, log in, add/complete/delete todos) used as the **capstone** of the Rancher Deep Dive course. The full step-by-step guide is in [`../capstone-todo-app.md`](../capstone-todo-app.md).

## Port plan

| Port | What |
|---|---|
| **8126** | Stage A: `php -S localhost:8126` (SQLite) |
| **8127** | Stage B: docker compose → nginx → PHP-FPM |
| **3312** | MySQL on the host (compose, or `kubectl port-forward` in Stage C) |
| 8129 / 8443 | Rancher (HTTP / HTTPS) |
| 80 / 443 | k3d-lab1 ingress (Traefik): `http://todo.127.0.0.1.sslip.io` |
| 5000 | k3d image registry (`localhost:5000` on the host, `k3d-lab-registry:5000` inside the cluster) |

## What's in this folder

```
todo-app/
├─ app/Http/Controllers/   AuthController, TodoController, HealthController (/readyz)
├─ app/Models/             User (hasMany todos), Todo
├─ database/migrations/    create_todos_table
├─ resources/views/        layouts/app, auth/login, auth/register, todos/index
├─ routes/web.php          guest + auth routes
├─ tests/Feature/          TodoTest (auth, CRUD, ownership, readiness)
├─ dev-router.php          router for `php -S`
├─ scripts/bootstrap.ps1   Stage A: adds the Laravel 12 skeleton, SQLite, migrate, test
├─ scripts/k8s-secrets.ps1 creates namespace "todo" + Secrets in a cluster
├─ Dockerfile              PHP-FPM image (multi-stage, Composer, opcache)
├─ docker/                 nginx template, PHP-FPM config, entrypoint
├─ docker-compose.yml      Stage B: web (nginx) + app (php-fpm) + mysql
└─ k8s/
   ├─ base/                ConfigMaps, MySQL StatefulSet, app Deployment (nginx sidecar), Service, Ingress, HPA
   ├─ overlays/k3d-local   Stage C: image from the k3d registry
   ├─ overlays/ghcr        Stage D: image from ghcr.io (tag updated by CI)
   ├─ overlays/rke2-vbox   Stage E: VirtualBox RKE2 (nginx ingress, Longhorn)
   └─ fleet.yaml           Rancher Continuous Delivery bundle
```

The Laravel framework files (`artisan`, `config/`, `public/index.php`, `composer.json`/`composer.lock`, …) are added by `scripts/bootstrap.ps1`. **Commit them after the first run** (but not `vendor/`, `.env` or `.env.docker`, which are ignored), so CI and Docker builds have `composer.lock`.

## Quick commands

```powershell
# Stage A: local dev with SQLite
PS> .\scripts\bootstrap.ps1
PS> php -S localhost:8126 -t public dev-router.php

# Stage B: containers with MySQL
PS> docker compose up -d --build        # http://localhost:8127, MySQL on localhost:3312

# Stage C: Kubernetes on k3d (managed by Rancher)
PS> docker build -t localhost:5000/todo-app:1.0.0 . ; docker push localhost:5000/todo-app:1.0.0
PS> .\scripts\k8s-secrets.ps1
PS> kubectl apply -k k8s/overlays/k3d-local   # http://todo.127.0.0.1.sslip.io
```
