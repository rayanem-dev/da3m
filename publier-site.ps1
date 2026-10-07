# Publie la page d'accueil (depot public da3m-site) : copie les fichiers, regenere version.json depuis appscript\Config.gs, commit et push.
#   .\publier-site.ps1                       -> publie
#   .\publier-site.ps1 -Message "texte"      -> message de commit personnalise
# Le depot da3m-site est clone a cote de celui-ci (dossier voisin "da3m-site") la premiere fois.
param([string]$Message = "mise a jour du site", [string]$Repo = "https://github.com/rayanem-dev/da3m-site.git")
$ErrorActionPreference = "Stop"
$src = $PSScriptRoot
$dest = Join-Path (Split-Path $src -Parent) "da3m-site"

# version.json = CFG.VERSION (le pied de page de l'editeur compare les deux : coche verte si identiques)
$cfg = Get-Content (Join-Path $src "appscript\Config.gs") -Raw
if ($cfg -match "VERSION:\s*'([^']+)'") { $version = $Matches[1] } else { throw "VERSION introuvable dans appscript\Config.gs" }
# N'ecrit version.json que s'il differe (sinon git signale une modification locale qui bloque ensuite "git pull")
$vf = Join-Path $src "version.json"; $vnew = '{"version":"' + $version + '"}'
$vold = ""; if (Test-Path $vf) { $vold = (Get-Content $vf -Raw).Trim() }
if ($vold -ne $vnew) { Set-Content -Path $vf -Value $vnew -Encoding ascii }
Write-Host "Version : $version"

if (-not (Test-Path (Join-Path $dest ".git"))) { git clone $Repo $dest; if ($LASTEXITCODE -ne 0) { throw "git clone a echoue" } }
else { git -C $dest pull --ff-only; if ($LASTEXITCODE -ne 0) { throw "git pull a echoue dans $dest" } }

$files = @("index.html", "manifest.json", "sw.js", "exec.json", "version.json", "confidentialite.html", "conditions.html", "icon-192.png", "icon-512.png", "icon-maskable-512.png", "apple-touch-icon.png", "favicon-32.png", "siraj-mark.svg", "siraj-word.svg", "bg-left.webp", "bg-right.webp")
foreach ($f in $files) {
  $from = Join-Path $src $f
  if (-not (Test-Path $from)) { throw "Fichier manquant : $f" }
  Copy-Item $from (Join-Path $dest $f) -Force
}

# Images des e-mails commerciaux (kit/emails) : dossier mail/
$mailSrc = Join-Path $src "mail"
if (Test-Path $mailSrc) {
  $mailDest = Join-Path $dest "mail"
  if (Test-Path $mailDest) { Remove-Item $mailDest -Recurse -Force }
  Copy-Item $mailSrc $mailDest -Recurse -Force
}

# Captures de l'aide integree (appscript/ViewsHelp.html) : dossier aide/<langue>/*.webp
$aideSrc = Join-Path $src "aide"
if (Test-Path $aideSrc) {
  $aideDest = Join-Path $dest "aide"
  if (Test-Path $aideDest) { Remove-Item $aideDest -Recurse -Force }
  Copy-Item $aideSrc $aideDest -Recurse -Force
}

git -C $dest add -A
$status = git -C $dest status --porcelain
if (-not $status) { Write-Host "Rien a publier : le site est deja a jour."; exit 0 }
git -C $dest commit -m "$Message (version $version)"
if ($LASTEXITCODE -ne 0) { throw "git commit a echoue" }
git -C $dest push
if ($LASTEXITCODE -ne 0) { throw "git push a echoue (connexion GitHub requise)" }
Write-Host "Publie. Le site sera a jour dans 1 a 2 minutes : https://rayanem-dev.github.io/da3m-site/"
