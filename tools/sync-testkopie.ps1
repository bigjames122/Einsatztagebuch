# Synchronisiert das Repo in die lokale XAMPP-Testkopie.
# config.php der Testkopie (lokale Zugangsdaten) wird NICHT ueberschrieben oder geloescht.
#
# Aufruf:  powershell -ExecutionPolicy Bypass -File tools\sync-testkopie.ps1
# Anderes Ziel:  ... -File tools\sync-testkopie.ps1 -Ziel D:\xampp\htdocs\etb-test

param(
    [string]$Ziel = 'C:\xampp\htdocs\etb-test'
)

$repo = Split-Path -Parent $PSScriptRoot

robocopy $repo $Ziel /MIR /XD .git .githooks tools docs /XF config.php .gitignore .gitattributes CLAUDE.md /NFL /NDL /NJH /NJS | Out-Null

# robocopy: Exit-Codes 0-7 sind Erfolg, ab 8 Fehler
if ($LASTEXITCODE -ge 8) {
    Write-Error "robocopy fehlgeschlagen (Exit-Code $LASTEXITCODE)"
    exit 1
}
Write-Host "Testkopie aktualisiert: $Ziel (config.php unveraendert)"
exit 0
