$ErrorActionPreference = "Continue"
Write-Host "Vérification des prérequis Moov Connect AI"
Write-Host "PHP :" (php -v | Select-Object -First 1)
Write-Host "Composer :" (composer -V)
Write-Host "Node :" (node -v)
Write-Host "npm :" (npm -v)
Write-Host "Flutter :" (flutter --version | Select-Object -First 1)
Write-Host "Docker :" (docker --version)
Write-Host "Python :" (python --version)
Write-Host "Les extensions PHP pdo_pgsql et pgsql sont requises pour Laravel."
php -m | Select-String -Pattern "pdo_pgsql|pgsql"
