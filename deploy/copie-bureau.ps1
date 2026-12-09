# A executer sur un PC du bureau (Windows 10/11) : rapatrie chaque jour les documents chiffres et les
# sauvegardes de la base du VPS, par SSH avec une cle reservee a cet usage. Voir deploy/LISEZMOI.md.
#
#   .\copie-bureau.ps1 -Serveur gec-copie@courrier.exemple.com -Cle $env:USERPROFILE\.ssh\gec_copie -Dossier D:\GEC-Copie
#   (ajouter -Installer pour programmer la copie chaque jour)
#
# Aucun document n'est jamais supprime sur ce PC. Texte volontairement sans accents (Windows PowerShell 5.1).

param(
    [Parameter(Mandatory = $true)][string]$Serveur,
    [Parameter(Mandatory = $true)][string]$Cle,
    [string]$Dossier = (Join-Path $env:USERPROFILE 'GEC-Copie-Serveur'),
    [switch]$Installer,
    [string]$Ssh = 'ssh.exe',
    [string]$Sftp = 'sftp.exe'
)

$ErrorActionPreference = 'Stop'

if ($Installer) {
    $arguments = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$PSCommandPath`" -Serveur $Serveur -Cle `"$Cle`" -Dossier `"$Dossier`""
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $arguments
    $declencheurs = @((New-ScheduledTaskTrigger -Daily -At '12:30'), (New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME))
    $reglages = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 6)
    Register-ScheduledTask -TaskName 'GEC - copie du serveur' -Action $action -Trigger $declencheurs -Settings $reglages -Force | Out-Null
    Write-Output 'Tache programmee : GEC - copie du serveur (chaque jour a 12 h 30 et a l''ouverture de session).'
    return
}

New-Item -ItemType Directory -Force $Dossier | Out-Null
$journal = Join-Path $Dossier 'journal.txt'

function Write-Journal([string]$message) {
    $ligne = '{0:yyyy-MM-dd HH:mm:ss} {1}' -f (Get-Date), $message
    Add-Content -Path $journal -Value $ligne -Encoding UTF8
    Write-Output $ligne
}

# Dossiers du serveur et leur place sur ce PC.
$racines = @{ '/var/lib/gec/documents/' = 'documents'; '/var/backups/gec/base/' = 'base' }
$options = @('-i', $Cle, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new')

try {
    [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
    $commande = 'find /var/lib/gec/documents /var/backups/gec/base -type f ! -name "*.partiel" -printf "%s|%T@|%p\n"'
    $liste = & $Ssh @options $Serveur $commande
    if ($LASTEXITCODE -ne 0) { throw "Connexion au serveur impossible (code $LASTEXITCODE)." }

    $aPrendre = @()
    foreach ($ligne in $liste) {
        $taille, $date, $distant = $ligne -split '\|', 3
        $racine = $racines.Keys | Where-Object { $distant -and $distant.StartsWith($_) } | Select-Object -First 1
        if (-not $racine) { continue }

        $relatif = $distant.Substring($racine.Length)
        if ($relatif -match '(^|/)\.\.(/|$)') { continue }

        $local = Join-Path (Join-Path $Dossier $racines[$racine]) ($relatif -replace '/', '\')
        $modifie = [DateTimeOffset]::FromUnixTimeSeconds([long][math]::Floor([double]::Parse($date, [Globalization.CultureInfo]::InvariantCulture))).UtcDateTime
        $present = Get-Item -LiteralPath $local -ErrorAction SilentlyContinue

        if ($present -and $present.Length -eq [long]$taille -and [math]::Abs(($present.LastWriteTimeUtc - $modifie).TotalSeconds) -lt 2) { continue }

        $aPrendre += [pscustomobject]@{ Distant = $distant; Local = $local; Taille = [long]$taille; Modifie = $modifie }
    }

    $echecs = 0
    # Par paquets : une coupure ne fait perdre que le paquet en cours.
    for ($i = 0; $i -lt $aPrendre.Count; $i += 100) {
        $paquet = $aPrendre[$i..([math]::Min($i + 99, $aPrendre.Count - 1))]
        $lot = Join-Path $Dossier 'lot.sftp'
        $instructions = foreach ($f in $paquet) {
            New-Item -ItemType Directory -Force (Split-Path $f.Local) | Out-Null
            # Le tiret devant « get » : un fichier en echec n'arrete pas les suivants.
            '-get "{0}" "{1}.part"' -f $f.Distant, ($f.Local -replace '\\', '/')
        }
        [IO.File]::WriteAllLines($lot, [string[]]$instructions, (New-Object System.Text.UTF8Encoding($false)))

        & $Sftp @options -q -b $lot $Serveur | Out-Null

        foreach ($f in $paquet) {
            $partiel = $f.Local + '.part'
            $recu = Get-Item -LiteralPath $partiel -ErrorAction SilentlyContinue
            if ($recu -and $recu.Length -eq $f.Taille) {
                Move-Item -LiteralPath $partiel -Destination $f.Local -Force
                (Get-Item -LiteralPath $f.Local).LastWriteTimeUtc = $f.Modifie
            } else {
                if ($recu) { Remove-Item -LiteralPath $partiel -Force -Confirm:$false }
                $echecs++
            }
        }
        Remove-Item -LiteralPath $lot -Force -Confirm:$false
    }

    if ($echecs -gt 0) { throw "$echecs fichier(s) non recu(s) sur $($aPrendre.Count)." }
    Write-Journal "OK : $($aPrendre.Count) fichier(s) copie(s), $(@($liste).Count) sur le serveur."
} catch {
    Write-Journal "ECHEC : $($_.Exception.Message)"
    exit 1
}
