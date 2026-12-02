# Day 2 — Building & Operating Clusters

**Book chapters:** 4, 6, 9, 14, 17 (+16 for GitOps)
**Labs:** 4 RKE2 cluster · 5 Backup & restore · 6 Load balancing, Ingress & TLS · 7 Helm · 8 Capstone Stage C: Todo app on Kubernetes

| Lab | Track V (VirtualBox) | Track D (Docker only) |
|---|---|---|
| 4 | 4V — Rancher builds RKE2 on 3 VMs | 4D — k3d HA cluster (3 servers, embedded etcd) |
| 5 | 5V — Snapshot **and restore** through Rancher | 5D — Snapshot/inspect with `k3s etcd-snapshot` |
| 6 | MetalLB + Ingress + TLS on RKE2 | ServiceLB + Ingress + TLS on k3d |
| 7, 8 | same | same (Lab 8 = Capstone Stage C on k3d-lab1) |

> 💾 **Memory tip (Track D, 16 GB):** `lab2` adds about 2.5 GB. Delete it after Lab 5 (`k3d cluster delete lab2`).

---

## Lab 4V — Rancher provisions an RKE2 cluster on your VMs (Ch 4 + Ch 6)

**Prerequisite:** all tests in `01-virtualbox-network-guide.md` §6 pass, including test 9 (`pong` from every VM).

### 4V.1 Define the cluster in Rancher

1. ☰ → **Cluster Management → Create**. Select **RKE2/K3s** (toggle at the top), then **Custom**.
2. **Cluster name:** `rke2-lab`
3. **Kubernetes Version:** the newest **v1.34.x+rke2** offered.
4. **Basics → Container Network:** `canal` (default) or `calico`. Both work with our network design.
5. Leave everything else at the defaults and click **Create**.

❓ **Ch 4 discussion:** RKE1 ran every component as a Docker container. RKE2 uses **containerd** and runs control-plane components as **static pods** managed by the kubelet. Why does that matter for security (CIS) and for Docker being removed from Kubernetes?

### 4V.2 Register the nodes

On the **Registration** tab:
1. Tick **Insecure** (our Rancher has a self-signed certificate).
2. Open **Show Advanced** and set **Node Public IP** = `192.168.56.1X` and **Node Private IP** = `10.10.10.1X` (the IPs of the node you're about to register).
3. Choose the roles and copy the command. It looks like this:

```bash
$ curl --insecure -fL https://192.168.56.1:8443/system-agent-install.sh | sudo sh -s - \
    --server https://192.168.56.1:8443 --label 'cattle.io/os=linux' \
    --token <TOKEN> --ca-checksum <CHECKSUM> \
    --address 192.168.56.11 --internal-address 10.10.10.11 \
    --etcd --controlplane --worker
```

| Node | Standard profile (32 GB) | Small profile (16 GB) |
|---|---|---|
| rke2-node1 | etcd + controlplane + worker | etcd + controlplane + worker |
| rke2-node2 | etcd + controlplane + worker | **worker** only |
| rke2-node3 | etcd + controlplane + worker | **worker** only |

**Register node1 first** and wait until it shows **Active** in the Machines tab (5–15 minutes on a laptop). Then register node2 and node3; they can go together. Remember to change the IPs in the command for each node.

### 4V.3 Watch it happen (on node1)

```bash
$ sudo journalctl -u rancher-system-agent -f        # the Rancher "plan" executor
$ sudo journalctl -u rke2-server -f                 # once RKE2 is installed
```

### 4V.4 Explore an RKE2 node

```bash
$ sudo cat /etc/rancher/rke2/config.yaml.d/50-rancher.yaml
$ sudo ls /var/lib/rancher/rke2/agent/pod-manifests/          # static pods!
$ export KUBECONFIG=/etc/rancher/rke2/rke2.yaml PATH=$PATH:/var/lib/rancher/rke2/bin
$ sudo -E kubectl get nodes -o wide
$ sudo -E kubectl -n kube-system get pods -o wide
$ sudo -E kubectl -n kube-system get helmcharts            # how RKE2 ships CNI, ingress, CoreDNS
$ sudo crictl --runtime-endpoint unix:///run/k3s/containerd/containerd.sock ps
```

❓ Find **etcd, kube-apiserver, kube-controller-manager, kube-scheduler** as pods, then compare with yesterday's single K3s process.
❓ The `INTERNAL-IP` column shows `10.10.10.x` and `EXTERNAL-IP` shows `192.168.56.x`. Which one does pod-to-pod traffic use, and why did we design it that way?

### 4V.5 Kubeconfig on the laptop

In Rancher, open **rke2-lab → ⋮ → Download KubeConfig** and save the file as `C:\Users\<you>\.kube\rke2-lab.yaml`.
```powershell
PS> $env:KUBECONFIG="$HOME\.kube\rke2-lab.yaml"
PS> kubectl get nodes
PS> Remove-Item Env:KUBECONFIG      # switch back to k3d-lab1 later
```

✅ **Checkpoint:** `rke2-lab` is **Active** with 3 nodes. Take a VirtualBox snapshot `rke2-ready` of each VM.

---

## Lab 4D — k3d high-availability cluster (Ch 4 concepts, K3s flavour)

```powershell
PS> k3d cluster create lab2 `
      --servers 3 --agents 1 `
      --image rancher/k3s:v1.34.4-k3s1 `
      --api-port 6551 -p "9080:80@loadbalancer" -p "9443:443@loadbalancer"
PS> kubectl config use-context k3d-lab2
PS> kubectl get nodes -o wide
PS> docker exec k3d-lab2-server-0 ls /var/lib/rancher/k3s/server/db/etcd
```

❓ Three servers means **embedded etcd** with quorum = 2. How many servers can fail before the API stops? Try it:
```powershell
PS> docker stop k3d-lab2-server-2
PS> kubectl get nodes                # still works (2/3)
PS> docker stop k3d-lab2-server-1
PS> kubectl get nodes                # times out: quorum lost
PS> docker start k3d-lab2-server-1 k3d-lab2-server-2
```

Import `lab2` into Rancher the same way as Lab 2.4 (name it `k3d-lab2`).

---

## Lab 5 — etcd backup & restore (Ch 9)

First, plant a **canary** in the cluster:
```powershell
PS> kubectl create namespace canary
PS> kubectl -n canary create configmap proof --from-literal=planted="$(Get-Date)"
```

### 5V — RKE2 through Rancher

1. **rke2-lab → Snapshots tab → Snapshot Now.** Wait until it shows *Active*.
2. On node1: `sudo ls -lh /var/lib/rancher/rke2/server/db/snapshots/`
3. Simulate an accident: `kubectl delete namespace canary`
4. In Rancher, open the snapshot's **⋮ → Restore**, choose **Only etcd**, and confirm. The cluster goes *Updating* for 5–10 minutes.
5. `kubectl -n canary get configmap proof -o yaml` → the canary is back. 🎉
6. Set a schedule: **Edit Config → etcd**: cron `0 */6 * * *`, retention 5. Note the **S3** option. Why is a snapshot that only exists on the etcd nodes dangerous?

### 5D — K3s embedded etcd (k3d-lab2)

```powershell
PS> docker exec k3d-lab2-server-0 k3s etcd-snapshot save --name before-chaos
PS> docker exec k3d-lab2-server-0 k3s etcd-snapshot list
PS> docker cp k3d-lab2-server-0:/var/lib/rancher/k3s/server/db/snapshots ./k3s-snapshots
PS> dir .\k3s-snapshots
```
Restoring needs `k3s server --cluster-reset --cluster-reset-restore-path=<file>` on a stopped server. In k3d, K3s is the container's main process, so watch the instructor demonstrate the restore on Track V.

### 5.x What an etcd backup does **not** protect (everyone)

```powershell
PS> kubectl -n canary run writer --image=busybox --restart=Never -- sh -c "echo important > /tmp/data; sleep 3600"
```
❓ Is `/tmp/data` in the etcd snapshot? Are PersistentVolume contents? Container images? Rancher's own settings (for a downstream cluster)? List what you'd also need to back up (Velero, Longhorn backups, the Rancher Backups operator, registry).

✅ **Track D:** `k3d cluster delete lab2` to free memory (remove it from Rancher too).

---

## Lab 6 — Load balancers, Ingress and TLS (Ch 14)

### 6.1 Deploy a demo app (everyone)

Save as `demo.yaml`:
```yaml
apiVersion: v1
kind: Namespace
metadata: { name: web }
---
apiVersion: apps/v1
kind: Deployment
metadata: { name: echo, namespace: web }
spec:
  replicas: 3
  selector: { matchLabels: { app: echo } }
  template:
    metadata: { labels: { app: echo } }
    spec:
      containers:
      - name: echo
        image: ghcr.io/stefanprodan/podinfo:6.7.1
        ports: [{ containerPort: 9898 }]
        env: [{ name: PODINFO_UI_MESSAGE, value: "Hello from Rancher Deep Dive" }]
---
apiVersion: v1
kind: Service
metadata: { name: echo, namespace: web }
spec:
  selector: { app: echo }
  ports: [{ port: 80, targetPort: 9898 }]
```
```powershell
PS> kubectl apply -f demo.yaml
PS> kubectl -n web get pods -o wide
```

### 6.2 Which ingress controller do I have?

```powershell
PS> kubectl get ingressclass
```
| Cluster | Typical result |
|---|---|
| k3d / K3s | `traefik` |
| RKE2 ≤ v1.35 | `nginx` (ingress-nginx) |
| RKE2 ≥ v1.36 | `traefik` (ingress-nginx retired upstream March 2026) |

### 6.3 Ingress by hostname

`sslip.io` turns any name with an IP in it into that IP (`demo.192.168.56.11.sslip.io → 192.168.56.11`), so we don't have to edit the hosts file.

| Track | Host to use |
|---|---|
| D (k3d-lab1, LB on host port 80) | `echo.127.0.0.1.sslip.io` |
| V (rke2-lab, ingress on every node) | `echo.192.168.56.11.sslip.io` |

`ingress.yaml` (replace `<CLASS>` and `<HOST>`):
```yaml
apiVersion: networking.k8s.io/v1
kind: Ingress
metadata: { name: echo, namespace: web }
spec:
  ingressClassName: <CLASS>
  rules:
  - host: <HOST>
    http:
      paths:
      - { path: /, pathType: Prefix, backend: { service: { name: echo, port: { number: 80 } } } }
```
```powershell
PS> kubectl apply -f ingress.yaml
PS> curl.exe http://<HOST>/
```
Offline? Add `127.0.0.1 echo.lab` (or `192.168.56.11 echo.lab`) to the Windows hosts file and use `echo.lab`.

### 6.4 Add a TLS certificate (Ch 14 "How to add an SSL certificate to an ingress")

```powershell
PS> docker run --rm -v ${PWD}:/w -w /w alpine/openssl req -x509 -nodes -newkey rsa:2048 `
      -days 30 -keyout tls.key -out tls.crt -subj "/CN=<HOST>" -addext "subjectAltName=DNS:<HOST>"
PS> kubectl -n web create secret tls echo-tls --cert=tls.crt --key=tls.key
```
Add this under `spec:` in `ingress.yaml` and apply it again:
```yaml
  tls:
  - hosts: [ <HOST> ]
    secretName: echo-tls
```
```powershell
PS> curl.exe -vk https://<HOST>/ 2>&1 | Select-String "subject|HTTP/"
```
❓ In production, who issues the certificate? Discuss cert-manager + Let's Encrypt or your company CA, and TLS **termination** at the ingress vs. **passthrough** at an external L4 load balancer.

### 6.5 Service type LoadBalancer

```powershell
PS> kubectl -n web expose deployment echo --name echo-lb --type LoadBalancer --port 8088 --target-port 9898
PS> kubectl -n web get svc echo-lb -w
```
- **Track D:** K3s's built-in **ServiceLB** (Klipper) fills in EXTERNAL-IP with the node containers' Docker IPs (172.x). Windows can't route to those, and k3d only forwards the ports you mapped at create time (80/443). So test from inside the cluster:
  ```powershell
  PS> kubectl run lbtest --rm -it --restart=Never --image=curlimages/curl -- curl -s http://<EXTERNAL-IP>:8088/
  ```
  ❓ How does ServiceLB work? (`kubectl -n kube-system get ds | Select-String svclb`, which uses hostPort DaemonSets.) How is that different from MetalLB?
- **Track V:** EXTERNAL-IP stays `<pending>`, because bare-metal RKE2 has no cloud load balancer. Install **MetalLB** (Ch 4 / Ch 14):

```powershell
PS> helm repo add metallb https://metallb.github.io/metallb
PS> helm install metallb metallb/metallb -n metallb-system --create-namespace --wait
```
`metallb-pool.yaml`:
```yaml
apiVersion: metallb.io/v1beta1
kind: IPAddressPool
metadata: { name: lab-pool, namespace: metallb-system }
spec:
  addresses: [ "192.168.56.200-192.168.56.220" ]
---
apiVersion: metallb.io/v1beta1
kind: L2Advertisement
metadata: { name: lab-l2, namespace: metallb-system }
spec:
  ipAddressPools: [ lab-pool ]
  interfaces: [ enp0s8 ]          # announce only on the host-only network
```
```powershell
PS> kubectl apply -f metallb-pool.yaml
PS> kubectl -n web get svc echo-lb          # EXTERNAL-IP 192.168.56.200
PS> curl.exe http://192.168.56.200:8088/
PS> arp -a | Select-String 192.168.56.200   # which node's MAC answered?
```

### 6.6 Stretch (Track V) — external HAProxy in front of the cluster (Ch 4 / Ch 14 TCP mode)

`haproxy.cfg`:
```
defaults
  mode tcp
  timeout connect 5s
  timeout client  60s
  timeout server  60s
frontend http_in
  bind *:8081
  default_backend ingress_http
backend ingress_http
  balance roundrobin
  option tcp-check
  server node1 192.168.56.11:80 check
  server node2 192.168.56.12:80 check
  server node3 192.168.56.13:80 check
```
```powershell
PS> docker run -d --name lab-haproxy -p 8081:8081 -v ${PWD}/haproxy.cfg:/usr/local/etc/haproxy/haproxy.cfg:ro haproxy:3.0
PS> curl.exe -H "Host: echo.192.168.56.11.sslip.io" http://localhost:8081/
```
Power off rke2-node3 and keep curling. ❓ What does `check` buy you? Compare round-robin DNS, passive LB and active LB (Ch 14).

---

## Lab 7 — Helm charts (Ch 17)

Use the **k3d-lab1** context.

### 7.1 Use a public chart and customise it

```powershell
PS> helm repo add podinfo https://stefanprodan.github.io/podinfo
PS> helm repo update
PS> helm show values podinfo/podinfo > podinfo-defaults.yaml
```
`my-values.yaml`:
```yaml
replicaCount: 2
ui:
  message: "Installed with Helm"
  color: "#0b6e4f"
ingress:
  enabled: true
  className: traefik
  hosts:
    - host: podinfo.127.0.0.1.sslip.io
      paths: [ { path: /, pathType: ImplementationSpecific } ]
```
```powershell
PS> helm install podinfo podinfo/podinfo -n apps --create-namespace -f my-values.yaml
PS> helm list -A
PS> curl.exe http://podinfo.127.0.0.1.sslip.io/
PS> helm upgrade podinfo podinfo/podinfo -n apps -f my-values.yaml --set replicaCount=4
PS> helm history podinfo -n apps
PS> helm rollback podinfo 1 -n apps
```
❓ Where does Helm store its release history? (`kubectl -n apps get secrets -l owner=helm`)

### 7.2 Build your own chart

```powershell
PS> helm create hello-chart
PS> tree /F hello-chart
```
1. In `values.yaml`, set `image.repository: nginx`, `image.tag: "1.27-alpine"`, `service.type: ClusterIP`.
2. Add a label to `templates/deployment.yaml` under `metadata.labels`: `course: rancher-deep-dive`.
3. Render, lint and install:
```powershell
PS> helm lint hello-chart
PS> helm template demo hello-chart | Select-String -Pattern "kind:|image:|course"
PS> helm install demo ./hello-chart -n apps
PS> helm package hello-chart        # → hello-chart-0.1.0.tgz
```

### 7.3 Helm through Rancher

1. **k3d-lab1 → Apps → Repositories → Create**: name `podinfo`, Target **http(s) URL**, `https://stefanprodan.github.io/podinfo`.
2. **Apps → Charts**, search *podinfo*, **Install** into namespace `apps-ui`, and change the UI message in the form or YAML.
3. **Apps → Installed Apps**: upgrade and roll back from the UI. ❓ It's the same Helm underneath. Prove it with `helm list -A`.

---

## Lab 8 — Capstone Stage C: deploy the Laravel Todo app to k3d through Rancher

Everyone did Stages A and B (laptop + docker compose) as Day 1 homework. Now the same app goes to Kubernetes:

1. Build `todo-app` and push it to the k3d registry (`localhost:5000/todo-app:1.0.0`).
2. `.\scripts\k8s-secrets.ps1`: namespace `todo` + Secret (APP_KEY, DB passwords), kept **out of Git**.
3. `kubectl apply -k k8s/overlays/k3d-local`: MySQL StatefulSet, a 2-replica Deployment (nginx + php-fpm sidecar, migration initContainer), Service, Ingress, HPA.
4. Open http://todo.127.0.0.1.sslip.io, then explore it in the Rancher UI: logs per container, Execute Shell, scaling, the PVC.
5. `kubectl -n todo port-forward svc/mysql 3312:3306` and look at the data with HeidiSQL.
6. Roll out 1.0.1 and roll it back.

👉 Full steps: **`capstone-todo-app.md` → Stage C**.

❓ Count the manual steps in this lab. Tomorrow (Lab 13) one click on **Run pipeline** does all of them: GitLab CI → GHCR → Rancher Fleet.

✅ **End of Day 2.** Track V: take VM snapshots `day2-done`.
