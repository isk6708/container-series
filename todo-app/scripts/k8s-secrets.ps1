<#
.SYNOPSIS
  Create the "todo" namespace and its Secrets in the current (or given) kube context.
  Secrets are NOT stored in Git - this script is run once per cluster.

.EXAMPLE
  PS> .\scripts\k8s-secrets.ps1                                   # current context
  PS> .\scripts\k8s-secrets.ps1 -Context rke2-lab                 # another cluster
  PS> .\scripts\k8s-secrets.ps1 -GhcrUser myghuser -GhcrToken ghp_xxx   # + pull secret for a private GHCR image
#>
param(
    [string]$Context      = (kubectl config current-context),
    [string]$Namespace    = "todo",
    [string]$DbPassword   = "todo_pass_change_me",
    [string]$RootPassword = "root_pass_change_me",
    [string]$GhcrUser     = "",
    [string]$GhcrToken    = ""
)
$ErrorActionPreference = "Stop"
Write-Host "Using kube context: $Context" -ForegroundColor Cyan

kubectl --context $Context create namespace $Namespace --dry-run=client -o yaml | kubectl --context $Context apply -f -

# Laravel APP_KEY = "base64:" + 32 random bytes
$bytes = New-Object byte[] 32
[System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$appKey = "base64:" + [Convert]::ToBase64String($bytes)

kubectl --context $Context -n $Namespace create secret generic todo-secrets `
    --from-literal=APP_KEY=$appKey `
    --from-literal=DB_PASSWORD=$DbPassword `
    --from-literal=MYSQL_ROOT_PASSWORD=$RootPassword `
    --dry-run=client -o yaml | kubectl --context $Context apply -f -

if ($GhcrToken) {
    kubectl --context $Context -n $Namespace create secret docker-registry ghcr-pull `
        --docker-server=ghcr.io --docker-username=$GhcrUser --docker-password=$GhcrToken `
        --dry-run=client -o yaml | kubectl --context $Context apply -f -
    Write-Host "Created image pull secret ghcr-pull"
}
kubectl --context $Context -n $Namespace get secrets
