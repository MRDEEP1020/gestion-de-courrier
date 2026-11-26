# Installe deux taches du Planificateur de taches Windows, sans fenetre, qui demarrent a l'ouverture de session : le planificateur chaque minute et la file d'attente. A utiliser en local seulement, la production passant par le cron et Horizon.

param([switch]$Desinstaller)

$ErrorActionPreference = 'Stop'
$projet = $PSScriptRoot
$noms = @('GEC - planificateur', "GEC - file d'attente")

if ($Desinstaller) {
    foreach ($nom in $noms) {
        if (Get-ScheduledTask -TaskName $nom -ErrorAction SilentlyContinue) {
            Unregister-ScheduledTask -TaskName $nom -Confirm:$false
            Write-Output "Tache supprimee : $nom"
        }
    }
    return
}

# Lance php.exe, le meme PHP que la ligne de commande, dans une console invisible (conhost --headless).
# Surtout pas php-win.exe : n'ayant aucune console, chaque commande qu'il lance (stty et mode CON au demarrage
# d'artisan, commandes planifiees, OCR) ouvrait sa propre fenetre cmd, qui clignotait plusieurs fois par minute.
$php = (& php -r 'echo PHP_BINARY;')
$conhost = Join-Path $env:SystemRoot 'System32\conhost.exe'
if (-not (Test-Path $conhost)) {
    throw "conhost.exe introuvable : $conhost"
}

# File d'attente :
# - notifications en premier : e-mails, cloche et push ne patientent plus derriere un OCR ou une conversion PDF/A ;
# - --max-time=3300 (55 min) : le worker reste en marche ; avec un declenchement chaque minute et IgnoreNew, l'ancien
#   --max-time=55 laissait le worker arrete pres d'une minute sur deux (declenchement saute pendant qu'il finissait) ;
# - --sleep=1 : une file vide est relue chaque seconde au lieu de trois.
$taches = @(
    @{ Nom = $noms[0]; Arguments = 'artisan schedule:run'; Limite = (New-TimeSpan -Minutes 30) },
    @{ Nom = $noms[1]; Arguments = 'artisan queue:work --queue=notifications,ocr,indexation,replication,default --max-time=3300 --sleep=1 --tries=3'; Limite = (New-TimeSpan -Hours 2) }
)

foreach ($tache in $taches) {
    $action = New-ScheduledTaskAction -Execute $conhost -Argument "--headless `"$php`" $($tache.Arguments)" -WorkingDirectory $projet

    # Repete la tache chaque minute, avec un declenchement a l'ouverture de session pour repartir apres un redemarrage.
    $chaqueMinute = New-ScheduledTaskTrigger -Once -At (Get-Date).AddSeconds(5) -RepetitionInterval (New-TimeSpan -Minutes 1)
    $ouverture = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME

    # Evite deux exemplaires en meme temps, un long job faisant simplement sauter les declenchements suivants.
    $reglages = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable `
        -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit $tache.Limite

    Register-ScheduledTask -TaskName $tache.Nom -Action $action -Trigger @($chaqueMinute, $ouverture) `
        -Settings $reglages -Description 'GEC - voir taches-windows.ps1 a la racine du projet' -Force | Out-Null

    Write-Output "Tache installee : $($tache.Nom) -> $conhost --headless $php $($tache.Arguments)"
}
