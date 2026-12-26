param (
    [switch]$SkipPush = $false
)

$ErrorActionPreference = "Stop"

Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  SAPIUS 2 - Despliegue Automatizado VPS" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan

# 1. Sincronizar y empujar cambios a GitHub
if (-not $SkipPush) {
    Write-Host "[1/3] Verificando estado local y sincronizando con GitHub..." -ForegroundColor Yellow

    $dirtySourceFiles = @()
    $modifiedFiles = git diff --name-only
    foreach ($file in $modifiedFiles) {
        if ($file -and -not ($file -like "public/build/*") -and $file -ne "composer.lock" -and $file -ne "package-lock.json") {
            $dirtySourceFiles += $file
        }
    }
    $stagedFiles = git diff --cached --name-only
    foreach ($file in $stagedFiles) {
        if ($file -and -not ($file -like "public/build/*") -and $file -ne "composer.lock" -and $file -ne "package-lock.json") {
            $dirtySourceFiles += $file
        }
    }

    if ($dirtySourceFiles.Count -gt 0) {
        Write-Error ("Tienes cambios locales sin commit en archivos fuente: " + ($dirtySourceFiles -join ", ") + ". Haz commit antes de desplegar.")
    }

    git fetch origin master
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Fallo al consultar origin/master."
    }

    $behindCount = [int](git rev-list --count HEAD..origin/master)
    if ($behindCount -gt 0) {
        Write-Host "Se detectaron $behindCount commit(s) nuevos en origin/master. Rebase + rebuild de public/build..." -ForegroundColor Cyan
        git checkout -- public/build 2>$null
        git clean -fd public/build 2>$null
        git rebase origin/master
        if ($LASTEXITCODE -ne 0) {
            Write-Error "Fallo el rebase contra origin/master. Resuelve conflictos manualmente."
        }

        cmd /c "npx tsc --noEmit && npm run build"
        if ($LASTEXITCODE -ne 0) {
            Write-Error "Fallo la compilación de frontend tras el rebase."
        }

        git add public/build
        git diff --cached --quiet
        if ($LASTEXITCODE -ne 0) {
            git commit -m "chore(build): rebuild frontend bundle after syncing remote commits"
            if ($LASTEXITCODE -ne 0) {
                Write-Error "Fallo al hacer commit de public/build."
            }
        }
    }

    Write-Host "Enviando cambios a GitHub..." -ForegroundColor Yellow
    git push origin master
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Fallo al enviar cambios con git push. Deteniendo despliegue."
    }
} else {
    Write-Host "[1/3] Omitiendo git push (--SkipPush activo)..." -ForegroundColor DarkGray
}

# 2. Comandos en el servidor VPS
Write-Host "[2/3] Ejecutando sincronización y caché en el VPS (test.sapius.com.mx y v2.sapius.com.mx)..." -ForegroundColor Yellow
$remoteScript = @'
set -e

deploy_app() {
    local APP_DIR="$1"
    local IS_V2="$2"

    echo "--- Desplegando en $APP_DIR ---"
    cd "$APP_DIR"
    git config core.filemode false
    if [ "$IS_V2" = "true" ]; then
        git update-index --assume-unchanged storage/app/public/.gitignore 2>/dev/null || true
    fi
    for pdf in politica-sapius.pdf tyc.pdf; do
        if [ -L "$APP_DIR/public/$pdf" ]; then
            rm -f "$APP_DIR/public/$pdf"
        fi
    done
    git checkout -- public/build composer.lock package-lock.json 2>/dev/null || true
    git clean -fd public/build 2>/dev/null || true
    git pull origin master
    COMPOSER_ALLOW_SUPERUSER=1 /usr/local/bin/ea-php83 /opt/cpanel/composer/bin/composer dump-autoload -o --no-interaction

    if [ "$IS_V2" = "true" ]; then
        for dir in public files images documentos uploads tareas config prides slider-index teachers; do
            mkdir -p "/home/wwsapi/SapiusProduction/storage/app/$dir"
            if [ -d "$APP_DIR/storage/app/$dir" ] && [ ! -L "$APP_DIR/storage/app/$dir" ]; then
                cp -rn "$APP_DIR/storage/app/$dir/." "/home/wwsapi/SapiusProduction/storage/app/$dir/" 2>/dev/null || true
            fi
            rm -rf "$APP_DIR/storage/app/$dir"
            ln -sfn "/home/wwsapi/SapiusProduction/storage/app/$dir" "$APP_DIR/storage/app/$dir"
        done
        mkdir -p /home/wwsapi/sapius2/storage/app/qa-bot/screenshots
        if [ -d "$APP_DIR/storage/app/qa-bot" ] && [ ! -L "$APP_DIR/storage/app/qa-bot" ]; then
            cp -rn "$APP_DIR/storage/app/qa-bot/." /home/wwsapi/sapius2/storage/app/qa-bot/ 2>/dev/null || true
            rm -rf "$APP_DIR/storage/app/qa-bot"
        fi
        ln -sfn /home/wwsapi/sapius2/storage/app/qa-bot "$APP_DIR/storage/app/qa-bot"
        chown -R wwsapi:wwsapi /home/wwsapi/sapius2/storage/app/qa-bot
        chmod -R 775 /home/wwsapi/sapius2/storage/app/qa-bot

        ln -sfn /home/wwsapi/SapiusProduction/storage/app/public "$APP_DIR/public/storage"
        mkdir -p "$APP_DIR/public/updates"
        ln -sfn /home/wwsapi/public_html/updates/detector "$APP_DIR/public/updates/detector"
        for item in CONTAJESS.pdf books docs; do
            if [ -e "/home/wwsapi/public_html/$item" ] && [ ! -e "$APP_DIR/public/$item" ]; then
                ln -sfn "/home/wwsapi/public_html/$item" "$APP_DIR/public/$item"
            fi
        done
    else
        mkdir -p "$APP_DIR/storage/app/qa-bot/screenshots"
        /usr/local/bin/ea-php83 artisan storage:link --force || true
        mkdir -p public/updates
    fi

    /usr/local/bin/ea-php83 artisan migrate --force
    /usr/local/bin/ea-php83 artisan optimize:clear
    /usr/local/bin/ea-php83 artisan config:cache
    /usr/local/bin/ea-php83 artisan route:cache
    /usr/local/bin/ea-php83 artisan view:cache
    chown -R wwsapi:wwsapi storage bootstrap/cache public/build public/updates
    chown wwsapi:nobody "$APP_DIR" "$APP_DIR/public"
    chmod 750 "$APP_DIR" "$APP_DIR/public"
    chmod -R 775 storage bootstrap/cache public/updates
    chmod 600 .env* 2>/dev/null || true
}

deploy_app "/home/wwsapi/sapius2" "false"
if [ -d "/home/wwsapi/v2.sapius.com.mx" ]; then
    deploy_app "/home/wwsapi/v2.sapius.com.mx" "true"
fi
'@

$normalizedScript = $remoteScript -replace "`r`n", "`n"
$b64 = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($normalizedScript))
ssh sapius-vps "echo $b64 | base64 -d | bash"
if ($LASTEXITCODE -ne 0) {
    Write-Error "Fallo en la ejecución remota en el VPS."
}

# 3. Comprobación de salud HTTP
Write-Host "[3/3] Verificando salud de los servidores..." -ForegroundColor Yellow
foreach ($url in @("https://sapius.com.mx", "https://test.sapius.com.mx")) {
    $response = curl.exe -sI $url | Select-String "HTTP/"
    Write-Host "$url -> $response" -ForegroundColor Green
    if (-not ($response -match "\b(200|302)\b")) {
        Write-Error "La comprobación de salud HTTP falló en $url. Se esperaba HTTP 200 o 302 y se recibió: $response"
    }
}

Write-Host "==========================================" -ForegroundColor Green
Write-Host "  Despliegue finalizado exitosamente!    " -ForegroundColor Green
Write-Host "==========================================" -ForegroundColor Green
