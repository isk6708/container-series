# Day 1 — Foundations & the Rancher Server

**Book chapters:** 1, 2, 3, 5, 7, 8
**Labs:** 1 Single-node Rancher · 2 k3d cluster + import · 3 Architecture exploration
**Tracks:** every Day 1 lab is **Track D** (Docker only). Track V participants do the same, and build their VMs in the evening (`01-virtualbox-network-guide.md`).

---

## Lab 1 — Run Rancher as a single Docker container (Ch 3)

**Goal:** start Rancher v2.14 on Docker Desktop, set the server URL correctly, and learn the limits of a single-node install.

### 1.1 Start Rancher

```powershell
PS> docker volume create rancher-data

PS> docker run -d --name rancher --restart=unless-stopped --privileged `
      -p 8129:80 -p 8443:443 `
      -v rancher-data:/var/lib/rancher `
      -e CATTLE_BOOTSTRAP_PASSWORD=RancherLab2026! `
      rancher/rancher:v2.14.3
```

| Flag | Why |
|---|---|
| `--privileged` | Rancher runs an embedded K3s ("local" cluster) **inside** the container. Running containers inside a container needs privileged mode. |
| `-p 8129:80 -p 8443:443` | Leaves host ports 80/443 free for k3d's ingress load balancer. 8129 follows the course port plan (8126+); port 8080 is not used anywhere. |
| `-v rancher-data:/var/lib/rancher` | All Rancher state (it's all Kubernetes objects, see Ch 1 "everything is a Kubernetes object") lives in this volume. |
| `CATTLE_BOOTSTRAP_PASSWORD` | Saves you digging through the logs for the generated password. |

Watch it start. This takes 2–5 minutes on a laptop:
```powershell
PS> docker logs -f rancher 2>&1 | Select-String -Pattern "Bootstrap|Listening|error" 
# Ctrl+C when https://localhost:8443/ping returns "pong":
PS> curl.exe -k https://localhost:8443/ping
```

> ⚠️ **PowerShell gotcha:** in Windows PowerShell 5.1, `curl` is an alias for `Invoke-WebRequest`. Always type **`curl.exe`** in this course.

### 1.2 First login and the server URL — read this before you click!

1. Browse to **https://localhost:8443** and accept the self-signed certificate warning.
2. Log in with `RancherLab2026!`, set a new admin password, and accept the terms.
3. **Server URL.** Every downstream cluster agent dials this URL, so it **must be reachable from inside every cluster you'll connect.** `localhost` is wrong: inside a k3d container or a VM, "localhost" means *that* machine.

| Your track | Set Server URL to |
|---|---|
| Track D only | `https://host.docker.internal:8443` |
| Track V (VirtualBox installed, host-only network set up) | `https://192.168.56.1:8443` |

To change it later: ☰ → **Global Settings → server-url**. Clusters that are already connected must then be re-registered, so get it right now.

### 1.3 Look inside the container

```powershell
PS> docker exec -it rancher kubectl get nodes
PS> docker exec -it rancher kubectl get pods -A
PS> docker exec -it rancher kubectl get settings.management.cattle.io server-url
```
❓ **Discuss:** which Kubernetes distribution is running inside the container? (Hint: `kubectl get nodes -o wide`, look at the version suffix.)

### 1.4 Back up a single-node Rancher (Ch 3 "Backing up the current Rancher server")

```powershell
PS> docker stop rancher
PS> docker run --rm -v rancher-data:/data -v ${PWD}:/backup busybox `
      tar czf /backup/rancher-data-$(Get-Date -Format yyyyMMdd-HHmm).tgz -C /data .
PS> docker start rancher
PS> dir rancher-data-*.tgz
```

❓ **Discuss (Ch 3 limitations):**
- What happens to Rancher if the laptop dies? What happens to the downstream **workloads**?
- Why is single-node fine for a lab or PoC but not for production?
- The supported path from single node to HA today is the **Rancher Backups operator**: back up, then restore into a Helm-installed Rancher on an RKE2/K3s cluster. The book's "cutover" method in Ch 3 follows the same idea.

✅ **Checkpoint:** `curl.exe -k https://localhost:8443/ping` returns `pong`, and you can see the **local** cluster in ☰ → Cluster Management.

---

## Lab 2 — Create a k3d cluster and import it into Rancher (Ch 8)

**Goal:** create a K3s cluster in Docker, import it, and see what Rancher can and can't do with an imported cluster.

### 2.1 Create a local image registry first (we use it on Day 3)

```powershell
PS> k3d registry create lab-registry --port 5000
# creates a container named "k3d-lab-registry", published on host port 5000
```

### 2.2 Create the cluster

```powershell
PS> k3d cluster create lab1 `
      --servers 1 --agents 2 `
      --image rancher/k3s:v1.34.4-k3s1 `
      --api-port 6550 `
      -p "80:80@loadbalancer" -p "443:443@loadbalancer" `
      --registry-use k3d-lab-registry:5000

PS> kubectl config get-contexts
PS> kubectl config use-context k3d-lab1
PS> kubectl get nodes -o wide
PS> docker ps --format "table {{.Names}}\t{{.Image}}\t{{.Ports}}"
```

❓ Each "node" is a Docker container. Which container is the load balancer, and what does it do?

### 2.3 Can the cluster reach Rancher? (Always test this before you import)

```powershell
# Track D
PS> kubectl run nettest --rm -it --restart=Never --image=curlimages/curl -- `
      curl -sk https://host.docker.internal:8443/ping
# Track V
PS> kubectl run nettest --rm -it --restart=Never --image=curlimages/curl -- `
      curl -sk https://192.168.56.1:8443/ping
```
Expected output: `pong`. If you don't get it, stop and fix it now (see `instructor-notes.md`).

### 2.4 Import

1. Rancher UI: ☰ → **Cluster Management → Import Existing → Generic**.
2. Cluster name: `k3d-lab1` → **Create**.
3. Copy the **second** command (the one with `--insecure`, because our certificate is self-signed). Run it in PowerShell with `curl.exe`:
```powershell
PS> curl.exe --insecure -sfL https://<server-url>/v3/import/<token>.yaml | kubectl apply -f -
PS> kubectl -n cattle-system get pods -w
```
4. After 1–3 minutes the cluster shows **Active** in Rancher.

### 2.5 Use the cluster through Rancher

1. Open **k3d-lab1 → Workloads → Deployments → Create**: name `hello`, image `nginx:1.27-alpine`, replicas 2.
2. Back in PowerShell: `kubectl get deploy,pods -l workload.user.cattle.io/workloadselector -A`.
3. Click **⋮ → Download KubeConfig** for the cluster and compare its `server:` field with your k3d kubeconfig. One talks to the cluster **through Rancher** (authenticated proxy), the other goes **directly**.
4. Click **Kubectl Shell** (the `>_` icon, top right) and run `kubectl get ns`.

### 2.6 What can Rancher do with an imported cluster? (Ch 8)

In Cluster Management, open **k3d-lab1 → ⋮ → Edit Config**.

❓ **Discuss:**
- You can see a **Kubernetes version** dropdown. Why can Rancher upgrade an *imported* **K3s/RKE2** cluster but not an imported EKS or kubeadm cluster? (Book: "Why are some imported clusters special?")
- What can't Rancher do here? Think about node provisioning, etcd snapshots and cluster deletion.
- Hosted clusters (Ch 5 & 7): EKS/AKS/GKE created *by* Rancher vs. imported. Who owns the control plane in each case?

✅ **Checkpoint:** `k3d-lab1` is **Active** and the `hello` deployment runs 2 pods.

---

## Lab 3 — Architecture exploration (Ch 2 + Ch 1 philosophy)

**Goal:** see Rancher's principles for yourself: everything is a Kubernetes object, the controller model, stateless agents.

### 3.1 "Everything is a Kubernetes object"

```powershell
PS> docker exec rancher kubectl get crd -o name | Select-String cattle.io | Measure-Object
PS> docker exec rancher kubectl get clusters.management.cattle.io
PS> docker exec rancher kubectl get clusters.provisioning.cattle.io -A
PS> docker exec rancher kubectl get users.management.cattle.io
```
Find the `c-xxxxx` ID of `k3d-lab1` and list its namespace in the local cluster:
```powershell
PS> docker exec rancher kubectl get all -n <c-xxxxx>
```
❓ Rancher 2.x has no MySQL. Where does Rancher keep its data, and why does that make the Rancher pods stateless?

### 3.2 The agents in the downstream cluster

```powershell
PS> kubectl -n cattle-system get deploy,pods
PS> kubectl -n cattle-system logs deploy/cattle-cluster-agent --tail=30
PS> kubectl get ns | Select-String "cattle|fleet"
```
❓ Who opens the connection: Rancher → cluster, or cluster → Rancher? Why does that design matter for firewalls and NAT (think about our laptop setup)?

### 3.3 Kubernetes control-plane components (Ch 2)

K3s packs **all** control-plane components into one process:
```powershell
PS> docker exec k3d-lab1-server-0 ps -o pid,args | Select-String "k3s"
PS> kubectl get --raw='/readyz?verbose'
PS> kubectl -n kube-system get lease
```
❓ Which leases show **leader election** for `kube-scheduler` and `kube-controller-manager`? Tomorrow we look at RKE2, which runs these as **static pods**. Compare the two.

### 3.4 Current state vs. desired state (Ch 2)

```powershell
PS> kubectl create deployment reconcile --image=nginx:1.27-alpine --replicas=3
PS> kubectl get pods -l app=reconcile -w        # second terminal
PS> kubectl delete pod -l app=reconcile --wait=false
```
Watch the ReplicaSet controller bring the count back to 3. Then:
```powershell
PS> kubectl get deploy reconcile -o jsonpath="{.spec.replicas} desired / {.status.availableReplicas} available"
```

### 3.5 Rancher isn't in the data path

```powershell
PS> docker stop rancher
PS> kubectl get pods -A                 # direct k3d context: still works
PS> curl.exe -s -o NUL -w "%{http_code}`n" http://localhost/   # Traefik still answers (404 = alive, no route yet)
```
In the browser, Rancher is gone. Start it again and watch `k3d-lab1` go from **Unavailable** back to **Active**:
```powershell
PS> docker start rancher
```
❓ What does this tell you about the risk of a single-node Rancher? Compare losing the **management plane** with losing the **workload plane**.

✅ **End of Day 1.** Clean up the test deployment: `kubectl delete deploy reconcile`.

**Homework (everyone):** Capstone **Stage A** (Laravel Todo app on `php -S localhost:8126`, SQLite then MySQL on 3312) and **Stage B** (docker compose on 8127). See `capstone-todo-app.md`. We check it together at 09:00 on Day 2.

**Homework (Track V):** build and test the 3 VMs following `01-virtualbox-network-guide.md`, including **test 9** (`curl -k https://192.168.56.1:8443/ping` from each VM). Snapshot them as `clean-os`.
