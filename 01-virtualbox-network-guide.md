# 01 — VirtualBox Lab Network Guide (Track V, optional)

This guide builds **3 Ubuntu VMs** that can talk to **each other**, to the **Windows 11 host**, and to the **internet**. Rancher, running in Docker Desktop on the host, will turn them into an RKE2 cluster on Day 2.

**Time needed:** about 90 minutes the first time, mostly Ubuntu installing and updating.

---

## 1. Why this network design?

VirtualBox has several network modes. Here's what each one gives us:

| Mode | VM → internet | VM ⇄ VM | Host → VM | Verdict |
|---|---|---|---|---|
| **NAT** (default) | ✅ | ❌ every VM gets the same 10.0.2.15 | ❌ (port forwarding only) | ❌ Unusable for a cluster |
| **Bridged** | ✅ | ✅ | ✅ | ⚠️ Needs IPs from the venue Wi-Fi; often blocked; IPs change between home and class |
| **Host-only** | ❌ | ✅ | ✅ | Half of what we need |
| **NAT Network** | ✅ | ✅ | ❌ | The other half |
| **NAT Network + Host-only** | ✅ | ✅ | ✅ | ✅ **Our design.** Works offline and the same anywhere |

So each VM gets **two network adapters**:

```
                         Windows 11 host
        ┌─────────────────────────────────────────────────┐
        │  Docker Desktop: Rancher  → listens on 0.0.0.0:8443
        │                                                 │
        │  "VirtualBox Host-Only Ethernet Adapter"        │
        │   192.168.56.1/24  ◄── host's IP on the lab LAN │
        └────────────┬────────────────────────────────────┘
                     │  Host-only network 192.168.56.0/24  (Adapter 2, static IPs)
     ┌───────────────┼───────────────────┬─────────────────────┐
     │ rke2-node1    │ rke2-node2        │ rke2-node3          │
     │ enp0s8 .56.11 │ enp0s8 .56.12     │ enp0s8 .56.13       │
     │ enp0s3 .10.11 │ enp0s3 .10.12     │ enp0s3 .10.13       │
     └───────────────┼───────────────────┴─────────────────────┘
                     │  NAT Network "RancherNAT" 10.10.10.0/24  (Adapter 1, default route)
                     ▼
              VirtualBox NAT engine (gateway 10.10.10.1) ──► Internet
```

| Purpose | Path |
|---|---|
| VM → internet (apt, image pulls) | Adapter 1 → NAT Network → 10.10.10.1 |
| VM ⇄ VM (etcd, kubelet, CNI overlay) | Adapter 1, NAT Network (unique IPs, holds the default route, so the CNI picks it up automatically) |
| VM → Rancher on host | Adapter 2 → `https://192.168.56.1:8443` |
| Laptop browser / kubectl → VM | Adapter 2 → `192.168.56.11-13` (NodePorts, Ingress, MetalLB IPs) |

### IP plan

| Host | Adapter 1 – NAT Network (`enp0s3`) | Adapter 2 – Host-only (`enp0s8`) | Role |
|---|---|---|---|
| Windows host | — | 192.168.56.1 | Rancher server (Docker) |
| rke2-base (template) | 10.10.10.10 | 192.168.56.10 | Template only, stays powered off |
| rke2-node1 | 10.10.10.11 | 192.168.56.11 | etcd + control plane + worker |
| rke2-node2 | 10.10.10.12 | 192.168.56.12 | see profile below |
| rke2-node3 | 10.10.10.13 | 192.168.56.13 | see profile below |
| MetalLB pool | — | 192.168.56.200 – 192.168.56.220 | LoadBalancer services (Day 2) |

### Sizing profiles

| Profile | Laptop | node1 | node2 | node3 | Cluster shape |
|---|---|---|---|---|---|
| **Small** | 16 GB | 2 vCPU / 4 GB | 2 vCPU / 2.5 GB | 2 vCPU / 2.5 GB | 1 × all-roles + 2 × worker |
| **Standard** | 32 GB | 2 vCPU / 4 GB | 2 vCPU / 4 GB | 2 vCPU / 4 GB | 3 × all-roles (HA etcd) |

Disk: **40 GB dynamically allocated** for each VM. Real usage is about 12 – 15 GB.

---

## 2. Create the two VirtualBox networks

### 2a. With the GUI

1. Open VirtualBox and go to **File → Tools → Network Manager**.
2. **Host-only Networks** tab:
   - Select **VirtualBox Host-Only Ethernet Adapter**. Create one if the list is empty.
   - **Adapter** tab: *Configure Adapter Manually*, IPv4 address **192.168.56.1**, mask **255.255.255.0**.
   - **DHCP Server** tab: **untick "Enable Server"**. We use static IPs.
   - Click **Apply**.
3. **NAT Networks** tab, then **Create**:
   - Name: **RancherNAT**
   - IPv4 Prefix: **10.10.10.0/24**
   - Enable DHCP: ✅. It's only used while installing Ubuntu; afterwards we set static IPs.
   - Click **Apply**.

### 2b. Or with PowerShell

```powershell
PS> $VBM = "C:\Program Files\Oracle\VirtualBox\VBoxManage.exe"

# NAT Network
PS> & $VBM natnetwork add --netname RancherNAT --network "10.10.10.0/24" --enable --dhcp on
PS> & $VBM natnetwork list

# Host-only adapter
PS> & $VBM list hostonlyifs          # note the exact Name, usually "VirtualBox Host-Only Ethernet Adapter"
PS> & $VBM hostonlyif ipconfig "VirtualBox Host-Only Ethernet Adapter" --ip 192.168.56.1 --netmask 255.255.255.0
PS> & $VBM dhcpserver modify --interface="VirtualBox Host-Only Ethernet Adapter" --disable
```

Check on Windows:
```powershell
PS> Get-NetIPAddress -IPAddress 192.168.56.1
```

---

## 3. Windows host: firewall and hosts file

The VMs must reach Rancher on the host at `192.168.56.1:8443`. Windows usually classes the host-only adapter as a **Public** network, which blocks inbound traffic. Run **PowerShell as Administrator**:

```powershell
# Allow the lab VMs to reach Rancher (8443/8129) and the local registry (5000)
PS> New-NetFirewallRule -DisplayName "RancherLab - TCP from VMs" `
      -Direction Inbound -Protocol TCP -LocalPort 8443,8129,5000 `
      -RemoteAddress 192.168.56.0/24 -Action Allow -Profile Any

# Allow ping from the VMs (useful for the connectivity tests)
PS> New-NetFirewallRule -DisplayName "RancherLab - ICMP from VMs" `
      -Direction Inbound -Protocol ICMPv4 -IcmpType 8 `
      -RemoteAddress 192.168.56.0/24 -Action Allow -Profile Any
```

Optional: add friendly names. Open Notepad **as Administrator**, edit `C:\Windows\System32\drivers\etc\hosts`, and append:
```
192.168.56.11  rke2-node1
192.168.56.12  rke2-node2
192.168.56.13  rke2-node3
```

> **Corporate VPN or third-party firewall?** Some VPN clients (GlobalProtect, Zscaler, Cisco AnyConnect, etc.) take over routing for private ranges or block host-only adapters. Disconnect the VPN during labs. If the venue LAN itself uses 192.168.56.0/24, change the host-only network to something like 192.168.77.0/24 and adjust every IP in this guide.

---

## 4. Build the template VM (`rke2-base`)

### 4a. Create the VM

In VirtualBox, click **New**:
- Name **rke2-base**, ISO = Ubuntu Server 24.04 ISO, **tick "Skip Unattended Installation"**
- Memory **4096 MB**, CPUs **2**
- Disk **40 GB**, not pre-allocated

Then go to **Settings → Network**:
- **Adapter 1**: Attached to **NAT Network**, Name **RancherNAT**
- **Adapter 2**: ✅ Enable, Attached to **Host-only Adapter**, Name **VirtualBox Host-Only Ethernet Adapter**
- Under **Advanced** for both adapters: Adapter Type *Intel PRO/1000 MT Desktop* (the default). This gives the names `enp0s3` / `enp0s8`.

Also in **Settings → System → Processor**, tick **Enable PAE/NX** if you see it.

### 4b. Install Ubuntu Server 24.04

Start the VM and accept the defaults, except:
- **Network:** `enp0s3` gets a DHCP address from 10.10.10.x and `enp0s8` stays unconfigured. That's fine for now.
- **Storage:** use the entire disk. You can untick *Set up this disk as an LVM group* to keep things simple.
- **Profile:** user `student`, server name `rke2-base`.
- ✅ **Install OpenSSH server**.
- Featured snaps: **none**.

When it's done, reboot, remove the ISO if asked, and log in.

### 4c. Prepare the OS (one time, in the template)

SSH from the laptop is easier for copy-paste. On first boot the VM has no host-only IP yet, so run the netplan step (4d) on the VM console first, then SSH in.

```bash
$ sudo apt update && sudo apt -y full-upgrade
$ sudo apt -y install curl jq open-iscsi nfs-common cryptsetup

# Longhorn (Day 3) needs iSCSI
$ sudo systemctl enable --now iscsid
$ echo iscsi_tcp | sudo tee /etc/modules-load.d/iscsi.conf
$ sudo modprobe iscsi_tcp

# Kubernetes doesn't want swap
$ sudo swapoff -a
$ sudo sed -i '/\sswap\s/ s/^/#/' /etc/fstab
$ sudo rm -f /swap.img

# Ubuntu's firewall is off by default. Make sure it stays off for the lab
$ sudo ufw disable

# Higher inotify limits (avoids the Rancher Logging / fluent-bit CrashLoop issue)
$ cat <<'EOF' | sudo tee /etc/sysctl.d/90-rancher-lab.conf
fs.inotify.max_user_watches = 524288
fs.inotify.max_user_instances = 1024
EOF
$ sudo sysctl --system

# Name resolution between nodes, plus a name for the Rancher host
$ cat <<'EOF' | sudo tee -a /etc/hosts
192.168.56.1   rancher-host
10.10.10.11    rke2-node1
10.10.10.12    rke2-node2
10.10.10.13    rke2-node3
EOF
```

### 4d. Static IPs with netplan

Stop cloud-init from rewriting the network config:
```bash
$ echo 'network: {config: disabled}' | sudo tee /etc/cloud/cloud.cfg.d/99-disable-network-config.cfg
$ sudo rm -f /etc/netplan/50-cloud-init.yaml
```

Create `/etc/netplan/60-lab.yaml` with the template IPs (`.10`):
```bash
$ cat <<'EOF' | sudo tee /etc/netplan/60-lab.yaml
network:
  version: 2
  ethernets:
    enp0s3:                       # Adapter 1 - NAT Network (default route, VM<->VM)
      dhcp4: false
      addresses: [10.10.10.10/24]
      routes:
        - to: default
          via: 10.10.10.1
      nameservers:
        addresses: [10.10.10.1, 1.1.1.1, 8.8.8.8]
    enp0s8:                       # Adapter 2 - Host-only (host<->VM)
      dhcp4: false
      addresses: [192.168.56.10/24]
EOF
$ sudo chmod 600 /etc/netplan/60-lab.yaml
$ sudo netplan apply
$ ip -br a
```
Check that `ip -br a` lists `enp0s3 UP 10.10.10.10/24` and `enp0s8 UP 192.168.56.10/24`. If your interface names are different, edit the YAML to match.

### 4e. Add the "personalise this clone" script

```bash
$ cat <<'EOF' | sudo tee /usr/local/bin/set-node.sh
#!/usr/bin/env bash
# Usage: sudo set-node.sh <1|2|3>
set -euo pipefail
N="$1"
hostnamectl set-hostname "rke2-node${N}"
sed -i "s#10\.10\.10\.10/24#10.10.10.1${N}/24#; s#192\.168\.56\.10/24#192.168.56.1${N}/24#" /etc/netplan/60-lab.yaml
sed -i "s/^127\.0\.1\.1.*/127.0.1.1 rke2-node${N}/" /etc/hosts
# Every clone needs its own machine-id (DHCP, RKE2 and Longhorn depend on it)
rm -f /etc/machine-id /var/lib/dbus/machine-id
systemd-machine-id-setup
ln -sf /etc/machine-id /var/lib/dbus/machine-id
# Every clone needs its own SSH host keys
rm -f /etc/ssh/ssh_host_*
ssh-keygen -A
echo "Done. Rebooting as rke2-node${N} ..."
reboot
EOF
$ sudo chmod +x /usr/local/bin/set-node.sh
$ sudo shutdown -h now
```

---

## 5. Clone the template three times

GUI: right-click **rke2-base → Clone**:
- Name `rke2-node1` (then `rke2-node2`, `rke2-node3`)
- **MAC Address Policy: "Generate new MAC addresses for all network adapters"** ← important
- Clone type: **Full clone**

Or with PowerShell:
```powershell
PS> foreach ($n in 1..3) { & $VBM clonevm rke2-base --name "rke2-node$n" --register --mode machine }
# Small profile: shrink node2/node3 to 2.5 GB
PS> & $VBM modifyvm rke2-node2 --memory 2560
PS> & $VBM modifyvm rke2-node3 --memory 2560
```
(`clonevm` creates new MAC addresses by default.)

**Start the clones one at a time.** Each one boots with the template IP `.10`, so two of them running at once would clash. On each VM's console:

```bash
$ sudo set-node.sh 1     # on rke2-node1
$ sudo set-node.sh 2     # on rke2-node2
$ sudo set-node.sh 3     # on rke2-node3
```

Tip: start the VMs with **Shift + Start → Headless start** to save memory, then work over SSH:
```powershell
PS> ssh student@192.168.56.11
```

---

## 6. Connectivity test matrix ✅

Run every test. Don't start Day 2 labs until **all** of them pass.

| # | From | Command | Expected |
|---|---|---|---|
| 1 | Laptop | `PS> ping 192.168.56.11` (and .12, .13) | Replies |
| 2 | Laptop | `PS> ssh student@192.168.56.12` | Login prompt |
| 3 | node1 | `$ ping -c2 rke2-node2` / `rke2-node3` | Replies (via 10.10.10.x) |
| 4 | node1 | `$ ping -c2 192.168.56.1` | Replies from the host |
| 5 | node1 | `$ ping -c2 1.1.1.1` and `$ curl -sI https://get.rke2.io \| head -1` | Replies / `HTTP/2 200` |
| 6 | node1 | `$ ip route` | `default via 10.10.10.1 dev enp0s3` |
| 7 | each node | `$ cat /etc/machine-id` | **Different** on every node |
| 8 | each node | `$ free -h` | Swap shows `0B` |
| 9 | node1 (after Lab 1) | `$ curl -k https://192.168.56.1:8443/ping` | `pong` |

Test 9 checks the whole path VM → host firewall → Docker Desktop port publishing → Rancher container. If it fails:

| Symptom | Cause / fix |
|---|---|
| `Connection timed out` | Windows firewall. Re-run step 3 and check `Get-NetFirewallRule -DisplayName "RancherLab*"` |
| `Connection refused` | Rancher isn't running or isn't published on 8443: `PS> docker ps` should show `0.0.0.0:8443->443/tcp` |
| Test 4 fails, 1 works | ICMP rule is missing (step 3) |
| Test 3 fails | Adapter 1 isn't on **RancherNAT**, or two VMs share an IP (clones started together) |
| Test 5 fails | DNS: try `resolvectl status`. Corporate venues may block 1.1.1.1/8.8.8.8, so keep 10.10.10.1 first |
| Every VM is very slow | Hyper-V coexistence mode (turtle icon) is expected. Use headless start, close browser tabs, use the Small profile |

---

## 7. Snapshot!

Once every test passes, power off each VM and take a snapshot called **`clean-os`**:

```powershell
PS> foreach ($n in 1..3) { & $VBM snapshot "rke2-node$n" take clean-os }
```

If a lab goes badly wrong, you can roll back in 30 seconds:
```powershell
PS> & $VBM controlvm rke2-node2 poweroff
PS> & $VBM snapshot rke2-node2 restore clean-os
```

---

## Appendix — Why not just put Rancher in a 4th VM?

You can, and it's closer to production (Chapter 3 assumes a Linux host). We keep Rancher in Docker Desktop because:
1. Track D participants (no VirtualBox) use the exact same Rancher setup.
2. It saves about 4 GB of RAM on the laptop.
3. It shows a real-world networking problem: the **server-url must be reachable from every downstream node.** That's the most common cause of clusters stuck in *"Waiting for agent to check in"* (Chapter 15).
