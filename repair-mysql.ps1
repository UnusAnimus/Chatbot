# MySQL Repair Script für XAMPP
# Repariert beschädigte Systemtabellen

Write-Host "[Reparatur] MySQL Reparatur-Script" -ForegroundColor Cyan
Write-Host "================================`n"

# 1. Stoppe MySQL falls es läuft
Write-Host "1. Stoppe MySQL..." -ForegroundColor Yellow
taskkill /F /IM mysqld.exe 2>$null
Start-Sleep -Seconds 2

# 2. Backup der beschädigten Dateien
Write-Host "2. Erstelle Backup..." -ForegroundColor Yellow
$backupDir = "C:\xampp\mysql\data\backup_$(Get-Date -Format 'yyyyMMdd_HHmmss')"
New-Item -ItemType Directory -Path $backupDir -Force | Out-Null
Copy-Item "C:\xampp\mysql\data\aria_log_control" -Destination $backupDir -ErrorAction SilentlyContinue
Copy-Item "C:\xampp\mysql\data\mysql\db.*" -Destination $backupDir -ErrorAction SilentlyContinue
Write-Host "   Backup erstellt: $backupDir" -ForegroundColor Green

# 3. Loesche problematische Aria-Log-Dateien
Write-Host "3. Loesche beschaedigte Aria-Logs..." -ForegroundColor Yellow
Remove-Item "C:\xampp\mysql\data\aria_log_control" -Force -ErrorAction SilentlyContinue
Remove-Item "C:\xampp\mysql\data\aria_log.*" -Force -ErrorAction SilentlyContinue

# 4. Starte MySQL im Recovery-Modus
Write-Host "4. Starte MySQL im Recovery-Modus..." -ForegroundColor Yellow
$mysqlProcess = Start-Process -FilePath "C:\xampp\mysql\bin\mysqld.exe" `
    -ArgumentList "--console --skip-grant-tables --skip-networking" `
    -WindowStyle Hidden -PassThru

Start-Sleep -Seconds 5

# 5. Repariere mysql.db Tabelle
Write-Host "5. Repariere mysql.db Tabelle..." -ForegroundColor Yellow
& "C:\xampp\mysql\bin\mysqlcheck.exe" --repair --use-frm mysql db

# 6. Stoppe Recovery-Modus
Write-Host "6. Stoppe Recovery-Modus..." -ForegroundColor Yellow
Stop-Process -Id $mysqlProcess.Id -Force
Start-Sleep -Seconds 2

Write-Host "`n[OK] Reparatur abgeschlossen!" -ForegroundColor Green
Write-Host "Starte jetzt MySQL ueber das XAMPP Control Panel neu." -ForegroundColor Cyan
