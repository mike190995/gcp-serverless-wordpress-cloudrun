<#
.SYNOPSIS
    Deploy / update the Serverless WordPress Cloud Run service on Google Cloud Platform.
#>
param(
    [string]$Project = "YOUR_GCP_PROJECT_ID",
    [string]$Region = "us-east1",
    [string]$Service = "serverless-wordpress",
    [string]$SqlInstance = "YOUR_GCP_PROJECT_ID:us-east1:wp-sql-instance",
    [string]$MediaBucket = "your-gcs-media-bucket",
    [string]$ServiceAccount = "wp-runner@YOUR_GCP_PROJECT_ID.iam.gserviceaccount.com",
    [switch]$SkipBuild
)

$ErrorActionPreference = "Stop"
$Image = "$Region-docker.pkg.dev/$Project/wp-repo/wordpress:latest"

if (-not $SkipBuild) {
    Write-Host "Building WordPress container via Cloud Build..." -ForegroundColor Cyan
    gcloud builds submit --project=$Project --region=$Region --config=cloudbuild.yaml . --quiet
}

Write-Host "Deploying $Service to Cloud Run ($Region)..." -ForegroundColor Cyan
gcloud run deploy $Service `
    --project=$Project `
    --region=$Region `
    --image=$Image `
    --platform=managed `
    --execution-environment=gen2 `
    --service-account=$ServiceAccount `
    --allow-unauthenticated `
    --port=8080 `
    --cpu=1 `
    --memory=1Gi `
    --min-instances=0 `
    --max-instances=5 `
    --concurrency=40 `
    --timeout=300 `
    --add-cloudsql-instances=$SqlInstance `
    --add-volume="name=wp-uploads,type=cloud-storage,bucket=$MediaBucket,mount-options=uid=33;gid=33;file-mode=0664;dir-mode=0775;implicit-dirs" `
    --add-volume-mount="volume=wp-uploads,mount-path=/var/www/wordpress/wp-content/uploads" `
    --set-env-vars="WORDPRESS_DB_NAME=wordpress,WORDPRESS_DB_USER=wp_user,CLOUD_SQL_CONNECTION_NAME=$SqlInstance,GCS_MEDIA_URL=https://storage.googleapis.com/$MediaBucket" `
    --set-secrets="WORDPRESS_DB_PASSWORD=wp-db-password:latest,WORDPRESS_AUTH_KEY=wp-auth-key:latest,WORDPRESS_SECURE_AUTH_KEY=wp-secure-auth-key:latest,WORDPRESS_LOGGED_IN_KEY=wp-logged-in-key:latest,WORDPRESS_NONCE_KEY=wp-nonce-key:latest,WORDPRESS_AUTH_SALT=wp-auth-salt:latest,WORDPRESS_SECURE_AUTH_SALT=wp-secure-auth-salt:latest,WORDPRESS_LOGGED_IN_SALT=wp-logged-in-salt:latest,WORDPRESS_NONCE_SALT=wp-nonce-salt:latest"
