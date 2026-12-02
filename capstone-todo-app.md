# Capstone: One Todo App, Five Environments

Build a real application once and carry it all the way: **laptop → containers → Kubernetes on Rancher → CI/CD with GHCR and GitOps → VirtualBox RKE2.**

**The app** (folder `todo-app/`): Laravel 12, PHP 8.4, nginx, users who register and log in, each with their own todo list. SQLite on the laptop, MySQL everywhere else.

| Stage | Where | Database | URL | When in the course |
|---|---|---|---|---|
| **A** Local dev | Windows: `php -S` | SQLite, then MySQL on 3312 | http://localhost:8126 | Day 1 homework (Day 2 09:00 check) |
| **B** Containers | Docker Compose: nginx + PHP-FPM + MySQL | MySQL `localhost:3312` | http://localhost:8127 | Day 1 homework |
| **C** Kubernetes | k3d-lab1, managed in Rancher | MySQL StatefulSet | http://todo.127.0.0.1.sslip.io | Day 2, after Lab 7 (replaces Lab 8) |
| **D** CI/CD + GitOps | GitLab CI (or GitHub Actions) → ghcr.io → Fleet | same | same | Day 3, Lab 13 |
| **E** VirtualBox (Track V) | rke2-lab via Fleet | MySQL on Longhorn | http://todo.192.168.56.11.sslip.io | Day 3, after Lab 10V |

```
 A  php -S :8126 ──► SQLite file
 B  browser :8127 ─► nginx ─► php-fpm ─► mysql (:3312 on host)
 C  browser ─► Traefik ─► Service todo-web ─► Pod [ nginx ⇄ php-fpm ] ─► Service mysql ─► StatefulSet mysql-0 (PVC)
 D  git push, then Run pipeline (manual) ─► GitLab CI: test ─► build+push ghcr.io ─► Trivy ─► commit new tag ─► Fleet pulls ─► rollout
 E  same Fleet bundle ─► rke2-lab (label lab-env=vbox) ─► overlay rke2-vbox
```

## Port plan (the whole course)

| Port | Used by |
|---|---|
| **8126** | Stage A: PHP built-in server |
| **8127** | Stage B: docker compose nginx |
| **3312** | MySQL on the host: compose, or `kubectl port-forward` |
| **8129** | Rancher HTTP (container port 80) |
| **8443** | Rancher HTTPS (container port 443) |
| 80 / 443 | k3d-lab1 load balancer (Traefik ingress) |
| 9080 / 9443 | k3d-lab2 (Day 2 Track D only) |
| 5000 | k3d image registry |

> Port 8080 isn't used anywhere in this course, and 3306 is left free for a local MySQL (e.g. Laragon's).

---

## Stage A: Local development on Windows (SQLite, port 8126)

**You need:** PHP 8.2+ and Composer. **Laragon Full** includes both (plus HeidiSQL). Check:
```powershell
PS> php -v
PS> composer --version
PS> php -m | Select-String "pdo_sqlite|pdo_mysql|mbstring|openssl|fileinfo"
```
Missing an extension? In Laragon use **Menu → PHP → Extensions**, or uncomment `extension=...` in `php.ini`.

### A.1 Bootstrap the app

```powershell
PS> cd <repo>\todo-app
PS> .\scripts\bootstrap.ps1
```
The script:
1. downloads the official **Laravel 12 skeleton** with `composer create-project`;
2. copies in only the skeleton files we don't have (our auth, todos, Docker and Kubernetes files always win);
3. sets `.env` for SQLite (`database/database.sqlite`) and `APP_URL=http://localhost:8126`;
4. runs `php artisan migrate`, creates `.env.docker` for Stage B with a fresh `APP_KEY`, and runs `php artisan test`.

### A.2 Run it with PHP's built-in server

```powershell
PS> php -S localhost:8126 -t public dev-router.php
```
Open **http://localhost:8126** → **Register** → add, tick and delete a few todos. Log out, then register a second user. ❓ Can user 2 see user 1's todos? Try to delete one of them by crafting the request yourself; the tests in `tests/Feature/TodoTest.php` prove you get **403**.

> `php artisan serve --port=8126` does the same thing. `dev-router.php` is the tiny router `artisan serve` uses: real files come from `public/`, everything else goes to Laravel.

Look around:
```powershell
PS> php artisan route:list --except-vendor
PS> php artisan migrate:status
PS> php artisan tinker      # >>> App\Models\Todo::with('user')->get()
PS> php artisan test
```

### A.3 Same code, MySQL database (still `php -S`)

Start **only** the MySQL container from Stage B:
```powershell
PS> docker compose up -d mysql      # MySQL 8.4 published on localhost:3312
```
Edit `.env`:
```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3312
DB_DATABASE=todo
DB_USERNAME=todo
DB_PASSWORD=todo_pass
```
```powershell
PS> php artisan config:clear
PS> php artisan migrate
PS> php -S localhost:8126 -t public dev-router.php
```
Connect HeidiSQL (or any client) to `127.0.0.1:3312`, user `todo` / `todo_pass`, and watch the `todos` table fill up. ❓ What changed in the code to switch databases? (Nothing, only configuration. That's the 12-factor idea Kubernetes depends on.)

Switch `.env` back to `DB_CONNECTION=sqlite` (and remove the other `DB_*` lines) when you're done.

✅ **Checkpoint A:** the app works on 8126 with SQLite **and** with MySQL on 3312; `php artisan test` is green.

**Commit the framework files now** so CI and Docker have `composer.lock`:
```powershell
PS> cd <repo>
PS> git add todo-app .gitlab-ci.yml ci-templates
PS> git commit -m "Todo Lab: Laravel app"
PS> git push origin dec-2026
```
(`vendor/`, `.env`, `.env.docker` and the SQLite file are ignored by `.gitignore`.)

---

## Stage B: Containers with Docker Compose (nginx 8127, MySQL 3312)

```powershell
PS> cd <repo>\todo-app
PS> docker compose up -d --build
PS> docker compose ps
PS> docker compose logs -f app        # migrations, then "ready to handle connections"
```
Open **http://localhost:8127** and register again. It's a new, empty MySQL database.

| Service | Image | Role |
|---|---|---|
| `web` | nginx:1.27-alpine | Port 8127 → hands every request to `app:9000` (FastCGI) |
| `app` | todo-app:dev (our `Dockerfile`) | PHP-FPM + Laravel; `RUN_MIGRATIONS=true` migrates on start |
| `mysql` | mysql:8.4 | Data in the named volume `todo-lab_mysql-data`; host port 3312 |

Read the `Dockerfile` together and discuss:
- **Multi-stage:** Composer runs in the first stage; the runtime image has no Composer, Git or dev dependencies.
- **Layer caching:** `composer.json`/`composer.lock` are copied before the code, so code changes don't reinstall packages.
- **`entrypoint.sh`:** runs `config:cache` at start, which bakes the **runtime** environment (env_file, Kubernetes ConfigMap/Secret) into Laravel. The same image runs everywhere; only the environment differs.
- **Logs to stderr:** `docker compose logs app` shows Laravel's log. No log files are hidden in the container.

Experiments:
```powershell
PS> docker compose exec app php artisan migrate:status
PS> docker compose exec mysql mysql -utodo -ptodo_pass todo -e "select id,title,done from todos;"
PS> docker compose restart app ; docker compose down ; docker compose up -d   # data survives (volume)
PS> docker compose down -v                                                   # data gone (volume deleted)
```
✅ **Checkpoint B:** app on 8127, data in MySQL on 3312, survives `down`/`up`.

> Stop Stage B before Stage C (`docker compose down`) to free memory and port 3312.

---

## Stage C: Deploy to Kubernetes on k3d, managed by Rancher

Prerequisites: Day 1 Lab 2 done, so `k3d-lab1` is imported into Rancher and was created with `--registry-use k3d-lab-registry:5000`.

### C.1 Build and push the image to the k3d registry

```powershell
PS> cd <repo>\todo-app
PS> kubectl config use-context k3d-lab1
PS> docker build --build-arg APP_VERSION=1.0.0 -t localhost:5000/todo-app:1.0.0 .
PS> docker push localhost:5000/todo-app:1.0.0
PS> curl.exe http://localhost:5000/v2/todo-app/tags/list
```
❓ We push to `localhost:5000` but the cluster pulls `k3d-lab-registry:5000/todo-app`. Why do the two names point at the same registry?

### C.2 Secrets (not in Git), then the manifests (in Git)

```powershell
PS> .\scripts\k8s-secrets.ps1            # namespace "todo" + Secret todo-secrets (APP_KEY, DB passwords)
PS> kubectl kustomize k8s/overlays/k3d-local | more    # read what will be applied
PS> kubectl apply -k k8s/overlays/k3d-local
PS> kubectl -n todo get pods -w
```
What you'll see: `mysql-0` starts, and the `todo-web` pods sit in **Init:0/1** while the `migrate` initContainer waits for MySQL, then go **2/2 Running** (nginx + php-fpm).

Open **http://todo.127.0.0.1.sslip.io**, register, add todos. Refresh a few times and watch the **footer**: `Served by todo-web-xxxx` changes between the 2 replicas, and you stay logged in because sessions are in MySQL.

### C.3 The same deployment in the Rancher UI

In Rancher, open **k3d-lab1 → Workloads**, namespace `todo`:
1. **Deployments → todo-web**: 2 pods, each with **2 containers**. Open **⋮ → View Logs** and switch between `nginx` and `php-fpm`.
2. **Pods → todo-web-… → ⋮ → Execute Shell**, container `php-fpm`:
   ```sh
   php artisan migrate:status
   php artisan about | head -20
   ```
3. **StatefulSets → mysql** and **Storage → PersistentVolumeClaims**: `data-mysql-0` (local-path).
4. **Service Discovery → Ingresses → todo-web** → click the host link.
5. **Scale** todo-web to 3 with the ＋ button. ❓ What does the HPA (`kubectl -n todo get hpa`) do about it?

Prefer the UI for applying too? `kubectl kustomize k8s/overlays/k3d-local | Set-Clipboard`, then in Rancher click **⊕ Import YAML** (top right), paste it and import.

### C.4 Reach the database on port 3312

```powershell
PS> kubectl -n todo port-forward svc/mysql 3312:3306
```
Connect HeidiSQL to `127.0.0.1:3312` (user `todo`, password from `k8s-secrets.ps1`; default `todo_pass_change_me`).

### C.5 Roll out version 1.0.1

1. Change something visible, e.g. the `<h1>My todos</h1>` in `resources/views/todos/index.blade.php`.
2. Build and push `1.0.1` (C.1 with the new tag).
3. Set `newTag: "1.0.1"` in `k8s/overlays/k3d-local/kustomization.yaml`, then:
```powershell
PS> kubectl apply -k k8s/overlays/k3d-local
PS> kubectl -n todo rollout status deploy/todo-web
PS> kubectl -n todo rollout history deploy/todo-web
PS> kubectl -n todo rollout undo deploy/todo-web      # and back again
```
❓ Every step here was manual: build, push, edit, apply. Stage D automates all of it.

### C.6 What the manifests teach (read `k8s/base/`)

| File | Concept | Book chapter |
|---|---|---|
| `app.yaml` | Sidecar pod (nginx + php-fpm share `localhost`), initContainer migrations, readiness `/readyz` (DB check) vs liveness `/up` | Ch 1, 2 |
| `mysql.yaml` | StatefulSet + volumeClaimTemplate, Secret-backed env | Ch 11 |
| `configmap.yaml` | 12-factor config; nginx config as a ConfigMap | Ch 17 |
| `ingress.yaml` | Host routing through Traefik | Ch 14 |
| `hpa.yaml` | CPU autoscaling 2–5 replicas | Ch 13 |
| `overlays/*` | Kustomize: one base, per-environment patches | Ch 16, 17 |

✅ **Checkpoint C:** the app runs on k3d with 2 replicas behind Traefik, and you can see and operate it in Rancher.

---

## Stage D: CI/CD with GitLab → GHCR → Rancher Fleet (GitOps)

```
 git push + Run pipeline ► GitLab CI ───────────────────────────────────────────┐
                            test (php artisan test, SQLite in memory)          │
                            build (docker build, push ghcr.io/<you>/todo-app)   │
                            scan  (Trivy HIGH/CRITICAL report)                  │
                            deploy: sed newTag in k8s/overlays/ghcr ─ commit ───┘
                                                         │ [skip ci]
 Rancher Fleet (in your laptop clusters) ◄── polls Git ──┘ ──► kustomize build ──► rolling update
```

**Why GitOps?** GitLab.com can't reach a cluster on your laptop, and you wouldn't want to store cluster credentials in CI anyway. The pipeline only writes to **Git**. Fleet, inside Rancher, **pulls** from Git and applies the changes (book Ch 16: push vs. pull CD).

### D.1 One-time setup

**GitHub (for GHCR):**
1. GitHub → Settings → Developer settings → **Personal access tokens (classic)** → scopes `write:packages` and `read:packages`. Copy the token.

**GitLab project** `isk6708/docker-kubernetes`:
2. **Settings → Access tokens → Add new token**: role *Maintainer* (or *Developer* if `dec-2026` isn't protected), scope `write_repository`. Copy it.
3. **Settings → CI/CD → Variables** (tick **Masked**; untick **Protect variable** unless `dec-2026` is a protected branch):

| Key | Value |
|---|---|
| `GHCR_USERNAME` | your GitHub user name, lowercase |
| `GHCR_TOKEN` | the GitHub token from step 1 |
| `GHCR_NAMESPACE` | GitHub user/org that owns the image, usually = `GHCR_USERNAME` |
| `GITLAB_PUSH_TOKEN` | the project access token from step 2 |

4. Replace `CHANGE-ME` in `todo-app/k8s/overlays/ghcr/kustomization.yaml` with your GHCR namespace (the first pipeline also does this).

### D.2 First pipeline run (manual)

The pipeline **never starts on its own**: `.gitlab-ci.yml` has a `workflow:` rule that only allows pipelines started from the GitLab web UI. Pushing code does nothing until you press the button. You decide when a build and release happens.

```powershell
PS> git add . ; git commit -m "ci: enable todo-app pipeline" ; git push origin dec-2026
```
In GitLab, open **Build → Pipelines → Run pipeline**, choose branch **`dec-2026`**, and click **Run pipeline**. Watch **test → build → scan → deploy**. When it's done:
- GitHub → your profile → **Packages → todo-app** shows tags `latest` and the commit SHA.
- **Make the package public** (Package settings → Change visibility), **or** create a pull secret in each cluster:
  `.\scripts\k8s-secrets.ps1 -GhcrUser <you> -GhcrToken <token>`
- A new commit `deploy(todo-app): <sha> [skip ci]` appears on `dec-2026`. It can't start another pipeline: pushes never do, and `[skip ci]` is a second safety net.
- Pull it locally: `git pull`.

### D.3 Hand the cluster to Fleet

Remove the manual Stage C deployment first. The PVC stays, so your data survives:
```powershell
PS> kubectl config use-context k3d-lab1
PS> kubectl delete -k k8s/overlays/k3d-local
PS> kubectl -n todo get pvc                       # data-mysql-0 is still there
```
In Rancher, go to ☰ **Continuous Delivery → Git Repos** (workspace `fleet-default`) → **Add Repository**:

| Field | Value |
|---|---|
| Name | `todo-lab` |
| Repository URL | `https://gitlab.com/isk6708/docker-kubernetes.git` |
| Branch | `dec-2026` |
| Paths | `todo-app/k8s` |
| Authentication | none for a public repo; private repo: **HTTP Basic** with a GitLab *deploy token* (`read_repository`) |
| Deploy To | Cluster `k3d-lab1` |

Watch the bundle go **Ready**: **Continuous Delivery → Bundles**, then `kubectl -n todo get pods`. Open http://todo.127.0.0.1.sslip.io. The footer shows **version = the commit SHA** built by CI.

Read `todo-app/k8s/fleet.yaml`:
- `kustomize.dir: overlays/ghcr`: what every target gets by default.
- `targetCustomizations`: clusters labelled `lab-env=vbox` get `overlays/rke2-vbox` instead (Stage E).
- `diff.comparePatches`: ignores `.spec.replicas`, because the HPA changes it and Fleet would otherwise report the bundle as **Modified**.

### D.4 The full loop, end to end

1. Change the page heading again, then `git commit` and `git push`. Nothing happens yet: the pipeline is manual.
2. GitLab: **Build → Pipelines → Run pipeline** on `dec-2026` (about 4–6 minutes).
3. The deploy job commits the new tag. Fleet notices it within about 15 seconds.
4. `kubectl -n todo get pods -w`: a rolling update. Refresh the browser: new heading and new version in the footer.

**Roll back the GitOps way:** `git revert <deploy-commit>` and push. No pipeline is needed: Fleet watches Git and rolls back on its own. Git is the source of truth.

**Break the build on purpose:** make a test fail (e.g. change `assertForbidden()` to `assertOk()`), push, and run the pipeline. It stops at **test**, nothing is built, and nothing is deployed.

### D.5 Using GitHub instead of GitLab

Mirror the repo to GitHub (GitLab: **Settings → Repository → Mirroring repositories**, push mirror), or push a copy there. Copy `ci-templates/github-actions/todo-app.yml` to `.github/workflows/todo-app.yml` in the GitHub copy and start it from **Actions → todo-app → Run workflow** (it's manual too). It does the same stages with the built-in `GITHUB_TOKEN`, so no secrets are needed. Point the Fleet Git Repo at the GitHub URL instead.

### D.6 Discussion (Ch 12 & 16)

- Where does each secret live? GHCR token → GitLab masked variable. Pull secret and `APP_KEY` → Kubernetes Secret (created by script, **never** in Git). Fleet's Git credentials → Rancher.
- The Trivy job only *reports* findings. What would change if you set `--exit-code 1`?
- Add the **Gatekeeper** allowed-registry policy (Lab 11.3) to namespace `todo` with `ghcr.io/<you>/`, `mysql`, `nginx`. Then try `kubectl -n todo run x --image=busybox`.

✅ **Checkpoint D:** `git push` + **Run pipeline** changes the running app with no `kubectl` from you.

---

## Stage E (Track V): The same app on VirtualBox RKE2

Prerequisites: `rke2-lab` is Active (Lab 4V) and **Longhorn** is installed (Lab 10V).

1. **Secrets** in rke2-lab (kubeconfig downloaded in Lab 4V.5):
   ```powershell
   PS> $env:KUBECONFIG = "$HOME\.kube\rke2-lab.yaml"
   PS> .\scripts\k8s-secrets.ps1            # add -GhcrUser/-GhcrToken if the package is private
   PS> Remove-Item Env:KUBECONFIG
   ```
2. **Label the cluster:** Rancher → Cluster Management → `rke2-lab` → **⋮ Edit Config → Labels**: `lab-env` = `vbox` → Save.
3. **Target it:** Continuous Delivery → Git Repos → `todo-lab` → **Edit** → Deploy To: add `rke2-lab` (or *All Clusters in the Workspace*).
4. Fleet deploys `overlays/rke2-vbox`: nginx ingress class, host `todo.192.168.56.11.sslip.io`, MySQL volume on **Longhorn**.
5. Open **http://todo.192.168.56.11.sslip.io** from the laptop.

**Failover drill:**
```powershell
PS> $env:KUBECONFIG = "$HOME\.kube\rke2-lab.yaml"
PS> kubectl -n todo get pod mysql-0 -o wide           # which VM?
PS> & $VBM controlvm rke2-node3 poweroff             # if mysql-0 runs on node3
```
About 5 minutes later `mysql-0` is recreated on another node, Longhorn re-attaches the volume, and **your todos are still there**. Compare that with what would happen with `local-path`.

> **No Longhorn yet?** Install the local-path provisioner (`kubectl apply -f https://raw.githubusercontent.com/rancher/local-path-provisioner/master/deploy/local-path-storage.yaml`) and change `longhorn` to `local-path` in `overlays/rke2-vbox`. **RKE2 v1.36+?** Change the ingress class `nginx` to `traefik`.

Now **one pipeline run updates both clusters**, k3d and RKE2, with the same tested image.

✅ **Checkpoint E:** the same image runs on two different Kubernetes distributions, each with its own overlay, from one Git repo.

---

## Stage F: Use the app in the Day 3 labs (optional extras)

| Lab | Try this with the Todo app |
|---|---|
| 5 Backup | Take an etcd snapshot, then `kubectl -n todo delete deploy todo-web` and restore it from Fleet/Git. ❓ Did etcd hold your **todos**? Make a real DB backup: `kubectl -n todo exec mysql-0 -- sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" todo' > todo.sql` |
| 9 Monitoring | Grafana → *Kubernetes / Compute Resources / Namespace (Pods)* for `todo`; alert when `kube_deployment_status_replicas_available{deployment="todo-web"} < 2` |
| 9 Logging | A `Flow` selecting `app: todo-web`, container `nginx`: an access log stream |
| 11 Gatekeeper | Allowed registries on namespace `todo` (see D.6) |
| 12 HPA | `kubectl -n todo run load --image=busybox:1.36 --restart=Never -- sh -c "while true; do wget -q -O- http://todo-web/up >/dev/null; done"` then `kubectl -n todo get hpa -w` |
| 14 Quotas | Move namespace `todo` into project `team-a` (Rancher → Projects/Namespaces → ⋮ Move). Does it still fit? |
| 15 Troubleshooting | Delete `todo-secrets` and restart a pod. Read the events, fix it with `k8s-secrets.ps1` |

---

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| `bootstrap.ps1`: `composer` not found | Use the Laragon terminal, or add Composer to PATH |
| 500 error, log says *No application encryption key* | Missing `APP_KEY`: `.env` (A), `.env.docker` (B), or Secret `todo-secrets` (C–E) |
| `could not find driver` | `pdo_mysql` (or `pdo_sqlite`) not enabled in `php.ini` |
| Port 3312 already in use | Stage B MySQL and `kubectl port-forward` both want 3312: `docker compose down` first |
| compose `app` exits: `/usr/local/bin/entrypoint: not found` | Windows line endings: the Dockerfile strips them; rebuild with `docker compose build --no-cache` |
| Pods stuck `Init:0/1` | MySQL not ready or wrong password: `kubectl -n todo logs deploy/todo-web -c migrate` |
| Pods `0/2 Ready`, `/readyz` returns 503 | Laravel can't reach MySQL: check `kubectl -n todo get pods,svc` and the Secret |
| `ErrImagePull` from `ghcr.io` (403/denied) | Package is private: make it public or create `ghcr-pull` with `k8s-secrets.ps1` |
| `ErrImagePull` `k3d-lab-registry:5000` | Cluster not created with `--registry-use`, or image not pushed to `localhost:5000` |
| Pipeline `build`: `denied: permission_denied` | `GHCR_TOKEN` lacks `write:packages`, or `GHCR_NAMESPACE` isn't yours |
| Pipeline `deploy`: `403` on git push | `GITLAB_PUSH_TOKEN` lacks `write_repository`, or the branch is protected for Developers |
| CI variables empty in the job | Variable marked **Protected** but the branch isn't protected |
| Pushed but no pipeline appeared | Expected: the pipeline is manual. **Build → Pipelines → Run pipeline** |
| Fleet bundle `ErrApplied`: *namespaces "todo" not found* or Secret missing | Run `k8s-secrets.ps1` on that cluster first |
| Fleet bundle **Modified** | Something changed live resources outside Git: delete them or revert the manual change |
| `todo.192.168.56.11.sslip.io` doesn't load | Ingress class mismatch (`kubectl get ingressclass`), or venue DNS blocks sslip.io (use the hosts file) |
