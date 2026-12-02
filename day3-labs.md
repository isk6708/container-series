# Day 3 — Production Readiness & Applications

**Book chapters:** 10, 11, 12, 13, 16, 18, 15
**Labs:** 9 Monitoring & logging · 10 Storage/Longhorn · 11 Gatekeeper & CIS · 12 Autoscaling · 13 CI/CD: GitLab → GHCR → Fleet (Capstone D) · 14 Quotas · 15 Troubleshooting

**Which cluster?**
| | Use |
|---|---|
| Track D | `k3d-lab1` |
| Track V, Standard profile | `rke2-lab` |
| Track V, Small profile | `k3d-lab1` for Lab 9, `rke2-lab` for Lab 10 |

Monitoring + Logging + Longhorn together need about 4 GB. If memory runs low, uninstall each app when its lab is done (**Apps → Installed Apps → Delete**).

---

## Lab 9 — Monitoring and logging (Ch 10)

### 9.1 Install Rancher Monitoring (Prometheus, Grafana, Alertmanager)

1. Cluster → **Apps → Charts → Monitoring → Install**.
2. Under **Prometheus**, set retention to `12h` and keep the default resource limits.
3. Install. It takes 3–6 minutes.
4. Check it: `kubectl -n cattle-monitoring-system get pods`
5. Cluster → **Monitoring**: open **Grafana**, **Prometheus Graph** and **Alertmanager**. Rancher proxies all three, so no ingress is needed.

### 9.2 Scrape your own application (Ch 10 "Adding custom application metrics")

The podinfo release from Lab 7 (namespace `apps`) exposes `/metrics`. Check the Service:
```powershell
PS> kubectl -n apps get svc podinfo --show-labels
PS> kubectl -n apps get svc podinfo -o jsonpath="{.spec.ports[*].name}"
```
`servicemonitor.yaml`:
```yaml
apiVersion: monitoring.coreos.com/v1
kind: ServiceMonitor
metadata: { name: podinfo, namespace: apps }
spec:
  selector:
    matchLabels: { app.kubernetes.io/name: podinfo }
  endpoints:
  - { port: http, path: /metrics, interval: 15s }
```
```powershell
PS> kubectl apply -f servicemonitor.yaml
PS> kubectl -n apps run load --image=curlimages/curl --restart=Never -- `
      sh -c "while true; do curl -s http://podinfo:9898/ >/dev/null; sleep 0.2; done"
```
In **Prometheus → Status → Targets**, find `serviceMonitor/apps/podinfo` (state **UP**). Then try these queries:
```
up{namespace="apps"}
rate(http_request_duration_seconds_count{namespace="apps"}[1m])
```

### 9.3 Alert rule (Ch 10 "Creating alert rules")

```yaml
apiVersion: monitoring.coreos.com/v1
kind: PrometheusRule
metadata: { name: podinfo-rules, namespace: apps }
spec:
  groups:
  - name: podinfo
    rules:
    - alert: PodinfoLowReplicas
      expr: kube_deployment_status_replicas_available{namespace="apps",deployment="podinfo"} < 2
      for: 1m
      labels: { severity: warning }
      annotations: { summary: "podinfo has fewer than 2 available replicas" }
```
```powershell
PS> kubectl apply -f podinfo-rules.yaml
PS> kubectl -n apps scale deploy podinfo --replicas=1
```
Watch **Prometheus → Alerts**: Pending → Firing (about 1–2 minutes), then **Alertmanager**. Scale back to 2.

### 9.4 Grafana dashboard (Ch 10 "Creating a Grafana dashboard")

In Grafana: **Dashboards → New → Add visualization**, data source **Prometheus**, query
`sum by (pod) (rate(http_request_duration_seconds_count{namespace="apps"}[1m]))` → title *podinfo RPS per pod* → Save.
❓ The dashboard lives inside the Grafana pod. How would you make it survive a reinstall? (Hint: a ConfigMap with the label `grafana_dashboard: "1"` in `cattle-dashboards`.)

### 9.5 Rancher Logging (Logging operator, formerly "Banzai Cloud", Ch 10)

1. **Apps → Charts → Logging → Install** with the defaults.
2. Send podinfo logs to **two** outputs, as in "writing logs to multiple log servers". We use the operator's `file` output as a stand-in for Elasticsearch/Loki/Splunk.

`logging.yaml`:
```yaml
apiVersion: logging.banzaicloud.io/v1beta1
kind: Output
metadata: { name: file-a, namespace: apps }
spec:
  file:
    path: /tmp/logs/a/${tag}/%Y%m%d-%H%M
    append: true
    buffer: { timekey: 1m, timekey_wait: 10s, timekey_use_utc: true }
---
apiVersion: logging.banzaicloud.io/v1beta1
kind: Output
metadata: { name: file-b, namespace: apps }
spec:
  file:
    path: /tmp/logs/b/${tag}/%Y%m%d-%H%M
    append: true
    buffer: { timekey: 1m, timekey_wait: 10s, timekey_use_utc: true }
---
apiVersion: logging.banzaicloud.io/v1beta1
kind: Flow
metadata: { name: podinfo-flow, namespace: apps }
spec:
  filters:
  - tag_normaliser: {}
  match:
  - select:
      labels: { app.kubernetes.io/name: podinfo }
  localOutputRefs: [ file-a, file-b ]
```
```powershell
PS> kubectl apply -f logging.yaml
PS> kubectl -n apps get flows,outputs           # ACTIVE = true, PROBLEMS = 0
# wait about 2 minutes for the buffer to flush, then:
PS> kubectl -n cattle-logging-system get pods | Select-String fluentd
PS> kubectl -n cattle-logging-system exec <fluentd-pod> -c fluentd -- sh -c "ls -R /tmp/logs | head -30"
```
❓ **Filtering (Ch 10):** add a `grep` filter so that only lines containing `GET` are kept. What's the difference between a `Flow`/`Output` and a `ClusterFlow`/`ClusterOutput`, and who should be allowed to create each one?

---

## Lab 10 — Persistent storage (Ch 11)

### 10D — Why local storage isn't enough (Track D, and a 5-minute warm-up for Track V)

`pvc-local.yaml`:
```yaml
apiVersion: v1
kind: Namespace
metadata: { name: storage-demo }
---
apiVersion: v1
kind: PersistentVolumeClaim
metadata: { name: data, namespace: storage-demo }
spec:
  accessModes: [ ReadWriteOnce ]
  storageClassName: local-path
  resources: { requests: { storage: 1Gi } }
---
apiVersion: apps/v1
kind: Deployment
metadata: { name: writer, namespace: storage-demo }
spec:
  replicas: 1
  selector: { matchLabels: { app: writer } }
  template:
    metadata: { labels: { app: writer } }
    spec:
      containers:
      - name: writer
        image: busybox:1.36
        command: [ "sh", "-c", "while true; do date >> /data/log.txt; sleep 5; done" ]
        volumeMounts: [ { name: data, mountPath: /data } ]
      volumes:
      - { name: data, persistentVolumeClaim: { claimName: data } }
```
```powershell
PS> kubectl apply -f pvc-local.yaml
PS> kubectl -n storage-demo get pod -o wide            # note the NODE
PS> kubectl -n storage-demo get pv -o yaml | Select-String -Context 0,6 nodeAffinity
PS> kubectl cordon <that-node>
PS> kubectl -n storage-demo delete pod -l app=writer
PS> kubectl -n storage-demo get pod -o wide            # Pending: why?
PS> kubectl uncordon <that-node>
```
❓ The data is pinned to one node. If that node dies, the data is gone. This is exactly the problem Longhorn solves.

> Longhorn needs iSCSI on each node. k3d nodes are minimal containers without it, so Longhorn is a **Track V** lab.

### 10V — Longhorn on rke2-lab

1. **rke2-lab → Apps → Charts → Longhorn → Install**. On the Small profile, set **Default Replica Count = 2**.
2. `kubectl -n longhorn-system get pods` (wait until everything is Running, about 5 minutes).
3. Open the Longhorn UI from the **Longhorn** menu item and look at the 3 nodes and their disks.
4. Apply `pvc-local.yaml` again, but with `storageClassName: longhorn` and namespace `storage-lh`.
5. In the Longhorn UI, check that the volume is **Healthy** with 2–3 replicas on different nodes.

**Node failure drill (Ch 11 "How does Longhorn work?"):**
```powershell
PS> kubectl -n storage-lh get pod -o wide                  # e.g. running on rke2-node3
PS> & $VBM controlvm rke2-node3 poweroff
```
- Within about 1 minute the Longhorn volume shows **Degraded**.
- After about 5 minutes (the pod's node-not-ready toleration) the pod is rescheduled, **re-attaches** the volume on another node, and `log.txt` keeps growing:
```powershell
PS> kubectl -n storage-lh exec deploy/writer -- tail -3 /data/log.txt
```
- Start node3 again and watch the replica **rebuild** in the UI.

**Snapshot and recurring backups:** in the volume → **Take Snapshot**, then look at **Recurring Jobs**. ❓ A Longhorn *snapshot* lives in the cluster. A Longhorn *backup* goes to S3/NFS. Which one survives losing the whole cluster?

➡️ **Track V:** Longhorn is ready, so this is the moment for **Capstone Stage E**: the Todo app's MySQL on a Longhorn volume in `rke2-lab`, deployed by Fleet (`capstone-todo-app.md`). Power off the node running `mysql-0` and check that your todos survive.

---

## Lab 11 — Security & compliance with OPA Gatekeeper (Ch 12)

### 11.1 Install Gatekeeper

```powershell
PS> helm repo add gatekeeper https://open-policy-agent.github.io/gatekeeper/charts
PS> helm install gatekeeper gatekeeper/gatekeeper -n gatekeeper-system --create-namespace --wait
PS> kubectl create namespace policy-demo
```
(Rancher's marketplace has also shipped an *OPA Gatekeeper* app. Upstream Helm is used here because it works the same on every cluster.)

### 11.2 Policy 1 — Deployments must have an `owner` label

`required-labels-template.yaml`:
```yaml
apiVersion: templates.gatekeeper.sh/v1
kind: ConstraintTemplate
metadata: { name: k8srequiredlabels }
spec:
  crd:
    spec:
      names: { kind: K8sRequiredLabels }
      validation:
        openAPIV3Schema:
          type: object
          properties:
            labels: { type: array, items: { type: string } }
  targets:
  - target: admission.k8s.gatekeeper.sh
    rego: |
      package k8srequiredlabels

      violation[{"msg": msg}] {
        provided := {l | input.review.object.metadata.labels[l]}
        required := {l | l := input.parameters.labels[_]}
        missing := required - provided
        count(missing) > 0
        msg := sprintf("missing required labels: %v", [missing])
      }
```
`required-labels-constraint.yaml`:
```yaml
apiVersion: constraints.gatekeeper.sh/v1beta1
kind: K8sRequiredLabels
metadata: { name: deploy-must-have-owner }
spec:
  enforcementAction: dryrun          # start in audit mode!
  match:
    kinds: [ { apiGroups: ["apps"], kinds: ["Deployment"] } ]
    namespaces: [ "policy-demo" ]
  parameters:
    labels: [ "owner" ]
```
```powershell
PS> kubectl apply -f required-labels-template.yaml
PS> Start-Sleep 10; kubectl apply -f required-labels-constraint.yaml
PS> kubectl -n policy-demo create deployment nolabel --image=nginx:1.27-alpine   # allowed (dryrun)
PS> Start-Sleep 60; kubectl get k8srequiredlabels deploy-must-have-owner -o jsonpath="{.status.violations}"
```
Now switch to enforcement: change `dryrun` to `deny` and apply again.
```powershell
PS> kubectl -n policy-demo create deployment nolabel2 --image=nginx:1.27-alpine  # DENIED
```
Create one that passes. `kubectl create deployment` can't set labels, so write the YAML yourself or use `kubectl create deployment ok --image=nginx:1.27-alpine --dry-run=client -o yaml`, add `owner: <you>` under `metadata.labels`, and apply.

### 11.3 Policy 2 — Only images from approved registries

```yaml
apiVersion: templates.gatekeeper.sh/v1
kind: ConstraintTemplate
metadata: { name: k8sallowedrepos }
spec:
  crd:
    spec:
      names: { kind: K8sAllowedRepos }
      validation:
        openAPIV3Schema:
          type: object
          properties:
            repos: { type: array, items: { type: string } }
  targets:
  - target: admission.k8s.gatekeeper.sh
    rego: |
      package k8sallowedrepos

      violation[{"msg": msg}] {
        container := input.review.object.spec.containers[_]
        ok := [r | r := input.parameters.repos[_]; startswith(container.image, r)]
        count(ok) == 0
        msg := sprintf("image %v is not from an approved registry %v", [container.image, input.parameters.repos])
      }
---
apiVersion: constraints.gatekeeper.sh/v1beta1
kind: K8sAllowedRepos
metadata: { name: approved-registries }
spec:
  enforcementAction: deny
  match:
    kinds: [ { apiGroups: [""], kinds: ["Pod"] } ]
    namespaces: [ "policy-demo" ]
  parameters:
    repos: [ "k3d-lab-registry:5000/", "ghcr.io/stefanprodan/" ]
```
```powershell
PS> kubectl -n policy-demo run bad --image=nginx:1.27-alpine                   # denied
PS> kubectl -n policy-demo run good --image=ghcr.io/stefanprodan/podinfo:6.7.1 # allowed
```
❓ **Ch 15 preview:** what would happen if you scoped this policy to **all** namespaces? Think about `cattle-system` and `kube-system`, and about how pods are created by ReplicaSets, not by you.

### 11.4 CIS scan (Ch 12 "How do I scan my cluster for security issues?")

**Track V on rke2-lab** (Track D: instructor demo):
1. **Apps → Charts → CIS Benchmark** (called **Compliance** in newer Rancher releases) → Install.
2. **CIS Benchmark / Compliance → Scan → Create**, profile `rke2-cis-*-permissive` → Create.
3. Open the report. Pick one **Fail** and one **Warn** item and read their remediation.
❓ What's the difference between the *permissive* and *hardened* profiles? Which RKE2 setting (`profile: cis`) closes most of the gaps?

---

## Lab 12 — Autoscaling (Ch 13)

```powershell
PS> kubectl create namespace scaling
PS> kubectl -n scaling create deployment php-apache --image=registry.k8s.io/hpa-example --port=80
PS> kubectl -n scaling set resources deploy php-apache --requests=cpu=200m --limits=cpu=500m
PS> kubectl -n scaling expose deploy php-apache --port 80
PS> kubectl -n scaling autoscale deploy php-apache --cpu-percent=50 --min=1 --max=6
PS> kubectl top nodes                    # metrics-server ships with both K3s and RKE2
```
Generate load (second terminal) and watch:
```powershell
PS> kubectl -n scaling run load-gen --image=busybox:1.36 --restart=Never -- `
      /bin/sh -c "while true; do wget -q -O- http://php-apache >/dev/null; done"
PS> kubectl -n scaling get hpa php-apache -w
```
Stop the load with `kubectl -n scaling delete pod load-gen` and watch it scale down. It's slow on purpose: the default scale-down stabilisation window is 5 minutes.

**Tune it with `autoscaling/v2`:**
```yaml
apiVersion: autoscaling/v2
kind: HorizontalPodAutoscaler
metadata: { name: php-apache, namespace: scaling }
spec:
  scaleTargetRef: { apiVersion: apps/v1, kind: Deployment, name: php-apache }
  minReplicas: 1
  maxReplicas: 6
  metrics:
  - type: Resource
    resource: { name: cpu, target: { type: Utilization, averageUtilization: 50 } }
  behavior:
    scaleDown:
      stabilizationWindowSeconds: 60
      policies: [ { type: Pods, value: 2, periodSeconds: 30 } ]
```
❓ **Discuss (Ch 13):** HPA vs. VPA (why should you not run both on CPU for the same workload?). When does the Cluster Autoscaler make sense? Hint: only where Rancher or the cloud can create nodes, not for our custom VMs.

---

## Lab 13 — CI/CD: GitLab CI → GHCR → Rancher Fleet (Ch 16) = Capstone Stage D

We take the Todo app from Lab 8 and remove every manual step. The pipeline lives in the course repo (`.gitlab-ci.yml`, and `ci-templates/github-actions/todo-app.yml` to copy into `.github/workflows/` on a GitHub copy):

| Stage | Job | What it does |
|---|---|---|
| test | `php artisan test` | Feature tests (auth, CRUD, ownership, readiness) on SQLite in memory |
| build | `docker build` + `push` | `ghcr.io/<you>/todo-app:<commit-sha>` and `:latest` |
| scan | Trivy | Reports HIGH/CRITICAL CVEs in the image (book Ch 12 + syllabus "image scanning") |
| deploy | GitOps commit | Writes the new tag into `todo-app/k8s/overlays/ghcr/kustomization.yaml` and pushes it with `[skip ci]` |

Rancher **Continuous Delivery (Fleet)** watches that folder and rolls out every new tag, so the cluster is never contacted by CI.

Steps (details in **`capstone-todo-app.md` → Stage D**):
1. GitHub PAT (`write:packages`) and a GitLab project access token (`write_repository`) → GitLab CI/CD variables `GHCR_USERNAME`, `GHCR_TOKEN`, `GHCR_NAMESPACE`, `GITLAB_PUSH_TOKEN`.
2. Push to `dec-2026`, then start the pipeline **by hand**: **Build → Pipelines → Run pipeline** (pushes never start it). Watch test → build → scan → deploy.
3. Make the GHCR package public, or create the `ghcr-pull` secret.
4. `kubectl delete -k k8s/overlays/k3d-local` (the PVC and your data stay), then Rancher → Continuous Delivery → Git Repos → Add: `https://gitlab.com/isk6708/docker-kubernetes.git`, branch `dec-2026`, path `todo-app/k8s`, target `k3d-lab1`.
5. Change the page heading → `git push` → **Run pipeline** → watch the new version appear in the footer without touching kubectl.
6. Break a test on purpose: the pipeline stops and nothing deploys. Roll back a release with `git revert`.

### 13.1 Secrets in pipelines (Ch 16 "Injecting secrets into a pipeline")

```powershell
PS> kubectl -n todo get secret todo-secrets -o jsonpath="{.data.APP_KEY}"
```
❓ Is base64 encryption? Map every secret in the Todo app to where it lives:

| Secret | Lives in | Never in |
|---|---|---|
| GHCR push token | GitLab masked CI variable | Git, image |
| GitLab push token | GitLab masked CI variable | Git |
| `APP_KEY`, DB passwords | Kubernetes Secret `todo-secrets` (created by `k8s-secrets.ps1`) | Git, image, ConfigMap |
| GHCR pull credentials | Kubernetes Secret `ghcr-pull` / Rancher **Storage → Secrets → Registry** | Git |
| Fleet's Git credentials | Rancher (Git Repo → Authentication) | Git |

### 13.2 Registries (Ch 16 "image repository")

- **Docker Hub:** where `mysql:8.4` and `nginx:1.27-alpine` come from (watch the pull rate limits).
- **ghcr.io:** our CI-built image; IAM is GitHub tokens.
- **k3d-lab-registry:5000:** the self-hosted registry used in Lab 8. Same image, different names inside and outside the cluster.
- **Harbor** (self-hosted with scanning and replication): instructor demo; it needs 2–3 GB more RAM than most laptops have left by Day 3.

### 13.3 Stretch (Track V): Capstone Stage E

Label `rke2-lab` with `lab-env=vbox`, add it to the Fleet Git Repo targets, and the **same commit** deploys to RKE2 with the `rke2-vbox` overlay (nginx ingress, Longhorn volume). See `capstone-todo-app.md` → Stage E.

---

## Lab 14 — Resource management (Ch 18)

### 14.1 Rancher Projects with quotas

1. Cluster → **Projects/Namespaces → Create Project**, name `team-a`.
2. **Resource Quotas** tab:
   - CPU Limit: Project `2000m`, Namespace default `1000m`
   - Memory Limit: Project `2Gi`, Namespace default `1Gi`
3. **Container Default Resource Limit** tab: CPU request `100m` / limit `200m`, memory request `64Mi` / limit `128Mi`.
4. **Create Namespace** inside `team-a`: `team-a-dev`.

```powershell
PS> kubectl -n team-a-dev get resourcequota,limitrange -o yaml | Select-String "cpu|memory"
PS> kubectl -n team-a-dev create deployment burst --image=nginx:1.27-alpine --replicas=8
PS> kubectl -n team-a-dev get deploy burst                  # READY 5/8: why 5?
PS> kubectl -n team-a-dev describe rs | Select-String "exceeded quota"
```
❓ Do the maths: namespace CPU limit 1000m ÷ default container limit 200m = 5 pods. What changes if a developer sets `limits.cpu: 50m` on the deployment?

### 14.2 The same thing in plain Kubernetes

```yaml
apiVersion: v1
kind: ResourceQuota
metadata: { name: compute, namespace: scaling }
spec:
  hard: { requests.cpu: "1", limits.cpu: "2", requests.memory: 1Gi, limits.memory: 2Gi, pods: "10" }
---
apiVersion: v1
kind: LimitRange
metadata: { name: defaults, namespace: scaling }
spec:
  limits:
  - type: Container
    default:        { cpu: 200m, memory: 128Mi }
    defaultRequest: { cpu: 100m, memory: 64Mi }
```
❓ **Cost (Ch 18):** Kubecost (now an IBM product) and the CNCF **OpenCost** project turn these requests into money. Why do requests, not actual usage, drive the bill on a shared cluster?

---

## Lab 15 — Troubleshooting drills (Ch 15)

Work in pairs. One person breaks it, the other fixes it, then swap.

### Drill A — Namespace stuck in `Terminating`

```powershell
PS> kubectl create namespace stuck
PS> kubectl -n stuck create configmap blocker --from-literal=a=b
PS> Set-Content fin-add.yaml 'metadata: {finalizers: ["example.com/never"]}'
PS> kubectl -n stuck patch configmap blocker --type merge --patch-file fin-add.yaml
PS> kubectl delete namespace stuck --wait=false
PS> kubectl get ns stuck -o jsonpath="{.status.conditions}"
```
**Fix:** find what is blocking it, then remove the finalizer:
```powershell
PS> kubectl api-resources --verbs=list --namespaced -o name | ForEach-Object { kubectl -n stuck get $_ --ignore-not-found --no-headers 2>$null }
PS> Set-Content fin-del.yaml 'metadata: {finalizers: null}'
PS> kubectl -n stuck patch configmap blocker --type merge --patch-file fin-del.yaml
```
❓ Why is "force-remove the namespace finalizer through the API" the **last** resort, not the first?

### Drill B — Gatekeeper blocks the platform

Apply a cluster-wide version of the Lab 11.3 constraint (remove `namespaces:`, keep `deny`), then:
```powershell
PS> kubectl -n cattle-system rollout restart deploy/cattle-cluster-agent
PS> kubectl -n cattle-system get rs,pods
PS> kubectl -n cattle-system describe rs | Select-String "denied"
```
**Fix:** set it back to `dryrun`, or exclude system namespaces (`excludedNamespaces: ["kube-*","cattle-*","fleet-*","gatekeeper-system","longhorn-system"]`). Check that the agent recovers.

### Drill C — A runaway app hogs a node

```powershell
PS> kubectl create namespace runaway
PS> kubectl -n runaway create deployment burner --image=busybox:1.36 --replicas=4 -- sh -c "while true; do :; done"
PS> kubectl top nodes; kubectl -n runaway top pods
```
**Fix:** apply a LimitRange (Lab 14.2) to `runaway`, then `kubectl -n runaway rollout restart deploy burner`. Check `kubectl top pods` again.

### Drill D — Cluster shows *Unavailable* in Rancher

```powershell
PS> docker stop rancher
PS> kubectl -n cattle-system logs deploy/cattle-cluster-agent --tail=20
PS> docker start rancher
```
❓ Read the agent errors. Now imagine the cause was a **wrong server-url**, an expired certificate, or a proxy. What would the log lines look like, and what would you check first?

### Drill E (Track V, Standard profile) — etcd health

```bash
$ sudo crictl --runtime-endpoint unix:///run/k3s/containerd/containerd.sock ps --name etcd -q
$ sudo crictl --runtime-endpoint unix:///run/k3s/containerd/containerd.sock exec <etcd-container-id> etcdctl \
    --cacert /var/lib/rancher/rke2/server/tls/etcd/server-ca.crt \
    --cert   /var/lib/rancher/rke2/server/tls/etcd/server-client.crt \
    --key    /var/lib/rancher/rke2/server/tls/etcd/server-client.key \
    endpoint health --cluster -w table
```
Then `sudo systemctl stop rke2-server` on **node3**, run the health check from node1 again, and start node3. ❓ Relate it to Ch 15 "etcd split-brain": why do we always run an **odd** number of etcd members, and why must you **never** restore different snapshots on different members?

---

## Course wrap-up

| Topic | What you did |
|---|---|
| Rancher server | Single-node install, server URL, backup, why HA matters |
| Cluster types | Imported K3s, Rancher-provisioned RKE2, hosted (discussed) |
| Day-2 ops | etcd snapshots/restore, monitoring, logging, storage, policy, scaling, quotas |
| Apps | Helm, Rancher Apps, Laravel Todo app from `php -S` to Kubernetes, GitLab CI → GHCR → Fleet GitOps |
| Troubleshooting | Finalizers, admission webhooks, noisy neighbours, agent connectivity, etcd |

**Clean-up at home:**
```powershell
PS> k3d cluster delete --all
PS> k3d registry delete --all
PS> docker rm -f rancher lab-haproxy; docker volume rm rancher-data
PS> cd todo-app; docker compose down -v
```
