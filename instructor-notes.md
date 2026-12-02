# Instructor Notes

## One week before

- [ ] Email `00-prerequisites.md` and `01-virtualbox-network-guide.md` to participants. Ask them to send a screenshot of the §7 self-check, plus the VM connectivity matrix for Track V.
- [ ] Check the image tags still exist: `docker pull rancher/rancher:v2.14.3`, `rancher/k3s:v1.34.4-k3s1`. Bump them in **all** files if needed:
      `Get-ChildItem *.md | % { (gc $_) -replace 'v2.14.3','<new>' | sc $_ }`
- [ ] Do a full dry run of Day 1–3 on a **16 GB** laptop. That's your worst case.
- [ ] Plan for the venue Wi-Fi: 20 laptops × ~6 GB of images. Bring a USB drive with `docker save` tarballs:
      `docker save rancher/rancher:v2.14.3 rancher/k3s:v1.34.4-k3s1 -o course-images.tar` → participants run `docker load -i course-images.tar`.
- [ ] Optional: a pre-built **rke2-base.ova** template (Ubuntu 24.04 with §4c–4e done), exported with *File → Export Appliance*. It saves Track V about an hour.

## Timing reality check

| Step | Typical laptop time |
|---|---|
| Rancher container first start | 2–5 min |
| k3d cluster create (images cached) | 30–60 s |
| Import → Active | 1–3 min |
| RKE2 node1 → Active (Track V) | 8–15 min (download + Hyper-V coexistence mode) |
| Monitoring app install | 3–6 min |
| Longhorn install | 4–8 min |
| etcd restore through Rancher | 5–10 min |

Start the RKE2 registration **before** the Ch 4 lecture, so the lecture runs while the nodes install.

## Top failures and fixes

| Symptom | Likely cause | Fix |
|---|---|---|
| `curl` returns HTML/objects in PowerShell | `curl` alias for `Invoke-WebRequest` | Use `curl.exe` |
| Import command hangs, cluster stuck *Pending / Waiting for agent* | Server URL not reachable from inside the cluster | Run the `nettest` pod (Lab 2.3); fix **Global Settings → server-url**; re-run the import command |
| `cattle-cluster-agent` CrashLoop: `x509` / `certificate signed by unknown authority` | Import command used without `--insecure`, or server-url changed after import | Re-run the **insecure** import command |
| Rancher container restarting | WSL memory too low (needs ≥ 4 GB free) | Raise `memory=` in `.wslconfig`; `wsl --shutdown`; close other apps |
| VMs can't reach `192.168.56.1:8443` | Windows Firewall / VPN client | `01-…` §3 rules; disconnect the VPN; check `docker ps` shows `0.0.0.0:8443` |
| All three VMs have the same IP / etcd member clash | Clones started before `set-node.sh` | Power off; run `set-node.sh` on each in turn; check machine-ids differ |
| RKE2 nodes NotReady after the laptop slept | Clock skew → certificates/etcd | On each VM: `sudo timedatectl set-ntp true; sudo systemctl restart rke2-server` (or `rke2-agent`) |
| VMs crawl, turtle icon | Hyper-V coexistence (WSL2) | Expected. Headless start, Small profile, close browsers |
| Port 80/443 already in use when creating k3d | IIS, Skype, another web server, old k3d cluster | `netstat -ano | findstr :80`; use `-p "8880:80@loadbalancer"` and adjust URLs |
| `sslip.io` names don't resolve | Venue DNS blocks it / offline | Windows hosts-file entries (`echo.lab`) |
| Logging pods CrashLoop | Low inotify limits | `01-…` §4c sysctl (VMs). For k3d: `wsl -d docker-desktop sysctl -w fs.inotify.max_user_instances=1024` |
| Longhorn volumes stuck *Attaching* | iscsid not running on a node | `sudo systemctl enable --now iscsid` |
| Gatekeeper denies Rancher system pods | Constraint scoped to all namespaces | That's Drill B. Set `dryrun` / add `excludedNamespaces` |

## Capstone (Todo app) checklist

- [ ] Run `todo-app\scripts\bootstrap.ps1` yourself, then **commit the generated Laravel files and `composer.lock`** to `dec-2026` **before** the course, so participants and CI start from the same lock file.
- [ ] Replace `CHANGE-ME` in `todo-app/k8s/overlays/ghcr/kustomization.yaml` with your GHCR namespace.
- [ ] GitLab CI/CD variables `GHCR_USERNAME`, `GHCR_TOKEN`, `GHCR_NAMESPACE`, `GITLAB_PUSH_TOKEN` are set. Run one pipeline end to end and make the `todo-app` package **public** on GitHub, so participants' clusters can pull without a secret.
- [ ] If participants push to the **shared** repo, they all bump the same tag file: let one person (the instructor) run the pipeline live and have everyone point Fleet at it, **or** have each participant fork the repo and use their own variables.
- [ ] The Fleet Git Repo needs the GitLab repo to be **public**, or a deploy token (`read_repository`) per participant.
- [ ] The pipelines are **manual only** (GitLab: Build → Pipelines → Run pipeline; GitHub: Actions → Run workflow). Pushes never start them.
- [ ] Pipeline time on GitLab shared runners: test about 2 min, build about 3 min, scan about 1 min. Start the first run before the Ch 16 lecture.

| Capstone failure | Fix |
|---|---|
| `bootstrap.ps1` blocked: *running scripts is disabled* | `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned` |
| Composer very slow at the venue | Run Stage A at home (it's homework) or share a `vendor.zip` |
| Compose `app` restarts, *Access denied for user 'todo'* | Old `mysql-data` volume with another password: `docker compose down -v` |
| k8s pods `Init:0/1` forever | `kubectl -n todo logs deploy/todo-web -c migrate`; usually the Secret is missing or wrong |
| 419 *Page expired* after scaling | Sessions must be in the DB (`SESSION_DRIVER=database`), and the `APP_KEY` must be the same in all pods (one Secret) |

## Reset commands

```powershell
# Rancher (loses all Rancher config!)
PS> docker rm -f rancher; docker volume rm rancher-data

# Capstone
PS> cd todo-app; docker compose down -v
PS> kubectl delete namespace todo          # also deletes the MySQL PVC

# k3d
PS> k3d cluster delete lab1
PS> k3d cluster list

# Track V — fastest: restore snapshots
PS> foreach ($n in 1..3) { & $VBM controlvm "rke2-node$n" poweroff; & $VBM snapshot "rke2-node$n" restore clean-os }
```
Without snapshots, on each VM: `sudo /usr/local/bin/rke2-uninstall.sh; sudo /usr/local/bin/rancher-system-agent-uninstall.sh`. Then delete the cluster in Rancher.

## Where the book is out of date (say this in class)

| Book (2022) | Today (Nov 2026) |
|---|---|
| RKE1 is the main distro (Ch 4, 6, 9, 15) | RKE1 EOL 31 Jul 2025; Rancher ≥ 2.12 can't manage it. Teach RKE2/K3s; keep RKE1 slides as context for people still migrating |
| RancherD | Discontinued |
| Rancher 2.6 UI | Rancher 2.14 UI: menus moved but the concepts are the same |
| PodSecurityPolicy mentions | Removed in K8s 1.25 → Pod Security Admission + Gatekeeper/Kyverno |
| Banzai Cloud Logging | Logging operator (kube-logging); same CRDs (`logging.banzaicloud.io`) |
| ingress-nginx everywhere | Retired upstream March 2026; RKE2 v1.36+ defaults to Traefik |
| Drone CI | Drone lives on inside Harness; GitHub Actions / GitLab CI / Fleet GitOps are more common now |
| Kubecost | IBM product; CNCF OpenCost is the open-source core |
| Rancher-Istio | Deprecated in Rancher 2.12 |
