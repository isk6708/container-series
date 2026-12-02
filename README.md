# Rancher Deep Dive — 3-Day Hands-On Course

Lab guide based on the course textbook **"Rancher Deep Dive" (Matthew Mattox, Packt, 2022, ISBN 978-1-80324-609-3)**, updated for the tools that are current in **November 2026**.

> **Why "updated"?** The book was written for Rancher 2.6 and leans on RKE1. Since then:
> - **RKE1 reached end of life on 31 July 2025.** Rancher 2.12+ cannot provision or manage RKE1 clusters. Every lab here uses **RKE2 or K3s** instead.
> - **RancherD** (Ch 2, Ch 4) has been discontinued — we explain it only as history.
> - **ingress-nginx retired upstream in March 2026.** RKE2 v1.36+ installs **Traefik** by default. The labs work with either controller.
> - The Banzai Cloud Logging operator is now the **kube-logging** Logging operator (still shipped as Rancher's *Logging* app).
> - Rancher **v2.14.x** is the current community line (supports Kubernetes 1.33 – 1.35).

---

## Lab environment at a glance

Every participant brings a **Windows 11 laptop**. There are two tracks, and every lab says which track it uses.

| | **Track D — Docker only** (required) | **Track V — Docker + VirtualBox** (optional) |
|---|---|---|
| Rancher server | Docker container on Docker Desktop | Same container |
| Downstream clusters | **k3d** (K3s in Docker containers) | k3d **plus** a 3-VM **RKE2** cluster built by Rancher |
| Minimum laptop | 16 GB RAM, 4 cores, 60 GB free disk | 16 GB RAM (32 GB recommended), 6+ cores, 150 GB free disk |
| Network setup | None | NAT Network + Host-only (see `01-virtualbox-network-guide.md`) |

```
                 Windows 11 laptop (host)
 ┌───────────────────────────────────────────────────────────────┐
 │  Docker Desktop (WSL2)                                        │
 │   ├─ rancher  (container)  → https://localhost:8443           │
 │   ├─ k3d-lab1 (1 server + 2 agents)  → imported into Rancher  │
 │   └─ registry (local image registry :5000)                    │
 │                                                               │
 │  VirtualBox (optional)                                        │
 │   Host-only  192.168.56.0/24   host = 192.168.56.1            │
 │   NAT Network 10.10.10.0/24    (VM ⇄ VM + internet)           │
 │   ├─ rke2-node1  192.168.56.11 / 10.10.10.11                  │
 │   ├─ rke2-node2  192.168.56.12 / 10.10.10.12                  │
 │   └─ rke2-node3  192.168.56.13 / 10.10.10.13                  │
 └───────────────────────────────────────────────────────────────┘
```

## Files in this pack

| File | Purpose | When |
|---|---|---|
| `00-prerequisites.md` | Laptop setup: Docker Desktop, WSL2 limits, CLI tools, image pre-pull | **Send to participants 1 week before** |
| `01-virtualbox-network-guide.md` | Track V: VirtualBox networking, building 3 Ubuntu VMs, connectivity tests | Before the course / Day 1 evening |
| `day1-labs.md` | Labs 1–3: Rancher single node, k3d import, architecture deep dive | Day 1 |
| `day2-labs.md` | Labs 4–8: RKE2 via Rancher, backup/restore, load balancing & ingress, Helm | Day 2 |
| `day3-labs.md` | Labs 9–15: monitoring & logging, Longhorn, Gatekeeper, scaling, CI/CD (GitLab → GHCR → Fleet), quotas, troubleshooting | Day 3 |
| `capstone-todo-app.md` | **Capstone:** Laravel Todo app (auth + MySQL + nginx) from `php -S :8126` → docker compose → k3d/Rancher → CI/CD → VirtualBox RKE2 | Day 1 homework → Day 3 |
| `todo-app/` | The capstone application: Laravel overlay, Dockerfile, compose, Kubernetes (Kustomize + Fleet) | Days 1–3 |
| `.gitlab-ci.yml`, `ci-templates/github-actions/todo-app.yml` | CI/CD pipelines (GitLab runs the first; copy the second to `.github/workflows/` on a GitHub copy): test → build → push to ghcr.io → Trivy → GitOps commit | Day 3 |
| `instructor-notes.md` | Timings, common failures and fixes, reset commands | Instructor only |

## Port plan

Port 8080 isn't used anywhere. Application ports start at 8126, and MySQL is published on 3312 so it never clashes with a local MySQL on 3306.

| Port | Used by |
|---|---|
| 8126 | Capstone A: `php -S localhost:8126` (Laravel, SQLite) |
| 8127 | Capstone B: docker compose nginx → PHP-FPM |
| 3312 | MySQL on the host (compose, or `kubectl port-forward svc/mysql 3312:3306`) |
| 8129 / 8443 | Rancher HTTP / HTTPS |
| 80 / 443 | k3d-lab1 Traefik ingress (`*.127.0.0.1.sslip.io`) |
| 9080 / 9443 | k3d-lab2 (Day 2, Track D) |
| 5000 | k3d image registry |

## 3-day schedule

| Time | Day 1 — Foundations & Rancher Server | Day 2 — Building & Operating Clusters | Day 3 — Production Readiness & Apps |
|---|---|---|---|
| 09:00 | Welcome, environment check | Recap; Ch 4 RKE2 deep dive | Recap; Ch 10 Monitoring & Logging |
| 10:00 | Ch 1 Rancher & Kubernetes history | Ch 6 Rancher-provisioned clusters | **Lab 9** Monitoring + Logging |
| 10:30 | *Break* | *Break* | *Break* |
| 10:45 | Ch 2 High-level architecture | **Lab 4** RKE2 custom cluster (V) / k3d HA (D) | Ch 11 Longhorn — **Lab 10** |
| 12:30 | *Lunch* | *Lunch* | *Lunch* |
| 13:30 | Ch 3 Single-node Rancher — **Lab 1** | Ch 9 Backup & recovery — **Lab 5** | Ch 12 Gatekeeper & CIS — **Lab 11**; Ch 13 Scaling — **Lab 12** |
| 15:00 | *Break* | *Break* | *Break* |
| 15:15 | Ch 5/7/8 Hosted & imported clusters — **Lab 2** | Ch 14 LB, Ingress, TLS — **Lab 6** | Ch 16 CI/CD — **Lab 13** (Capstone D: GitLab → GHCR → Fleet); Ch 18 quotas — **Lab 14** |
| 16:30 | **Lab 3** Architecture exploration | Ch 17 Helm — **Lab 7**; **Lab 8** Capstone C: Todo app on k3d via Rancher | Ch 15 Troubleshooting — **Lab 15**; wrap-up |
| 17:00 | Close. Homework: **Capstone A + B** (Todo app on 8126 and 8127); Track V: build VMs | Close | Close |

## Chapter → lab map

| Book chapter | Lab |
|---|---|
| 1 Introduction to Rancher and Kubernetes | Lecture |
| 2 Rancher & Kubernetes high-level architecture | Lab 3 |
| 3 Creating a single node Rancher | Lab 1 |
| 4 Creating an RKE and RKE2 cluster | Lab 4 |
| 5 Rancher on a hosted Kubernetes cluster | Lecture + demo |
| 6 Creating an RKE cluster using Rancher (now RKE2) | Lab 4 |
| 7 Deploying a hosted cluster with Rancher | Lecture |
| 8 Importing an externally managed cluster | Lab 2 |
| 9 Cluster configuration backup and recovery | Lab 5 |
| 10 Monitoring and logging | Lab 9 |
| 11 Storage with Longhorn | Lab 10, Capstone E |
| 12 Security & compliance with OPA Gatekeeper | Lab 11 |
| 13 Scaling in Kubernetes | Lab 12 |
| 14 Load balancer configuration and SSL certificates | Lab 6 |
| 15 Rancher & Kubernetes troubleshooting | Lab 15 |
| 16 CI/CD pipeline and image registry | Lab 13 (Capstone D) |
| 17 Creating and using Helm charts | Lab 7, Lab 8 (Kustomize, Capstone C) |
| 18 Resource management | Lab 14 |

## Repository

This folder is the `dec-2026` branch of <https://gitlab.com/isk6708/docker-kubernetes>. Rancher Fleet deploys the capstone from `todo-app/k8s` on that branch.

## Conventions

- `PS>` = run in **PowerShell** on the Windows laptop.
- `$` = run in a **Linux shell** (a VirtualBox VM, or `docker exec`).
- Placeholders look like `<THIS>`. Replace them, including the angle brackets.
- **Rancher URL** used throughout:
  - Track D only → `https://host.docker.internal:8443`
  - Track V → `https://192.168.56.1:8443` (this address works for k3d clusters too, so Track V participants use it everywhere)
