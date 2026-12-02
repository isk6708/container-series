# 00 — Participant Prerequisites (Windows 11)

Finish this **before Day 1**. It takes about 45–60 minutes, and most of that is downloading. Venue Wi-Fi gets slow when 20 people pull images at once, so please pre-pull at home (step 6).

---

## 1. Hardware check

| Resource | Track D (Docker only) | Track V (Docker + 3 VMs) |
|---|---|---|
| RAM | 16 GB minimum | 16 GB works with the *small* VM profile; **32 GB recommended** |
| CPU | 4 cores | 6+ cores |
| Free disk | 60 GB (SSD) | 150 GB (SSD) |
| Windows | Windows 11 Home / Pro / Enterprise, 23H2 or newer | Same |
| BIOS | Intel VT-x / AMD-V **enabled** | Same |

To check virtualization: open **Task Manager → Performance → CPU** and look for **Virtualization: Enabled**.

You also need **local administrator rights**. Corporate laptops often block WSL2 or Docker Desktop, so check with your IT team early.

---

## 2. Enable WSL2

```powershell
PS> wsl --install --no-distribution
PS> wsl --update
PS> wsl --version          # WSL version should be 2.x
```
Reboot if Windows asks you to.

### Limit how much memory WSL2 can use (important on 16 GB laptops)

Create `C:\Users\<you>\.wslconfig`:

```ini
[wsl2]
memory=8GB        # Track D on 16 GB: 8GB. Track V on 16 GB: 6GB. On 32 GB: 12GB
processors=4
swap=4GB
```
Then restart WSL with `PS> wsl --shutdown`.

---

## 3. Install Docker Desktop

1. Download it from <https://www.docker.com/products/docker-desktop/> and install it with **"Use WSL 2 instead of Hyper-V"** ticked.
2. Start Docker Desktop and accept the licence.
   > Docker Desktop is free for personal use, education and small businesses. Larger organisations need a paid subscription. Check your situation.
3. Go to **Settings → Resources → Advanced** and confirm that it follows the WSL limits.
4. Leave Docker Desktop's built-in Kubernetes **off**. We use k3d instead.
5. Test it:
```powershell
PS> docker version
PS> docker run --rm hello-world
```

---

## 4. Install the CLI tools

Use **winget** from PowerShell. Run PowerShell as Administrator if winget asks for it.

```powershell
PS> winget install -e --id Kubernetes.kubectl
PS> winget install -e --id Helm.Helm
PS> winget install -e --id Git.Git
PS> winget install -e --id Derailed.k9s          # optional, a nice terminal UI
```

**k3d** (runs K3s clusters inside Docker). Pick one way:

```powershell
# Option A — Chocolatey
PS> choco install k3d -y

# Option B — download the binary manually
#   https://github.com/k3d-io/k3d/releases  →  k3d-windows-amd64.exe
#   rename it to k3d.exe and put it in a folder on your PATH, e.g. C:\tools\
```

Close PowerShell, open a new window, and check:

```powershell
PS> kubectl version --client
PS> helm version            # needs 3.18 or newer for Rancher 2.12+
PS> k3d version
PS> git --version
```

### PHP and Composer for the capstone app (Stage A)

Install **Laragon Full** (<https://laragon.org>). It bundles PHP 8.x, Composer, MySQL and HeidiSQL. Or install PHP 8.2+ from <https://windows.php.net> plus Composer-Setup from <https://getcomposer.org>. Check:
```powershell
PS> php -v                 # 8.2 or newer
PS> composer --version
PS> php -m | Select-String "pdo_sqlite|pdo_mysql|mbstring|openssl|fileinfo"   # all five listed
```

### Accounts for the CI/CD lab (Day 3)

- A **GitLab** account with access to the course repository (`gitlab.com/isk6708/docker-kubernetes`, branch `dec-2026`), or your own fork of it.
- A **GitHub** account. The pipeline pushes images to **ghcr.io**, so create a *Personal access token (classic)* with `write:packages` and `read:packages` and keep it somewhere safe.

### Check that the course ports are free

```powershell
PS> foreach ($p in 8126,8127,8129,8443,3312,5000,80,443) {
      $c = Get-NetTCPConnection -LocalPort $p -State Listen -ErrorAction SilentlyContinue
      "{0,-5} {1}" -f $p, $(if ($c) { "IN USE by PID $($c[0].OwningProcess)" } else { "free" }) }
```
Port 3306 can stay in use by a local MySQL (e.g. Laragon); the course uses **3312**.

---

## 5. (Track V only) Install VirtualBox

1. Install **VirtualBox 7.1 or newer** from <https://www.virtualbox.org/wiki/Downloads>.
2. Download the **Ubuntu Server 24.04 LTS** ISO (about 3 GB): <https://ubuntu.com/download/server>.
3. Read **`01-virtualbox-network-guide.md`** and, if you can, build the VMs before Day 2.

> ⚠️ **About Hyper-V and VirtualBox together.** Docker Desktop uses WSL2, and WSL2 switches on the Windows hypervisor. With it on, VirtualBox runs **through** Hyper-V instead of directly on the CPU. A small **green turtle icon** in the VM's status bar shows this mode. It works, but VMs are slower, especially on older CPUs. That's expected for this course, so **don't** turn Hyper-V off, because Docker Desktop would stop working.

---

## 6. Pre-pull images at home (saves the venue Wi-Fi)

```powershell
PS> docker pull rancher/rancher:v2.14.3
PS> docker pull rancher/k3s:v1.34.4-k3s1
PS> docker pull ghcr.io/k3d-io/k3d-proxy:5.8.3
PS> docker pull ghcr.io/k3d-io/k3d-tools:5.8.3
PS> docker pull registry:2
PS> docker pull curlimages/curl:latest
PS> docker pull nginx:1.27-alpine
PS> docker pull mysql:8.4
PS> docker pull php:8.4-fpm-alpine
PS> docker pull php:8.4-cli-alpine
PS> docker pull composer:2
```

> The instructor will confirm the exact tags a few days before the course. If a tag doesn't exist, any **v2.14.x** Rancher and any **v1.33 / v1.34** K3s tag will work. Browse the tags at <https://hub.docker.com/r/rancher/k3s/tags>. Match the k3d-proxy/tools tags to the output of `k3d version`.

---

## 7. Final self-check

```powershell
PS> docker info --format "{{.MemTotal}}"   # should be about the memory= value you set
PS> kubectl version --client
PS> helm version
PS> k3d version
PS> docker images | findstr rancher
PS> php -v; composer --version
```

Everything works? You're ready. 🎉
