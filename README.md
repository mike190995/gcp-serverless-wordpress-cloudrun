# Production Serverless WordPress on Google Cloud Run Gen2

[![Google Cloud Run](https://img.shields.io/badge/Compute-Cloud_Run_Gen2-4285F4?style=flat-square&logo=google-cloud)](https://cloud.google.com/run)
[![Cloud SQL](https://img.shields.io/badge/Database-Cloud_SQL_MySQL_8.0-3367D6?style=flat-square&logo=google-cloud)](https://cloud.google.com/sql)
[![Cloud Storage](https://img.shields.io/badge/Storage-GCS_FUSE_Mount-4285F4?style=flat-square&logo=google-cloud)](https://cloud.google.com/storage)
[![Secret Manager](https://img.shields.io/badge/Security-Google_Secret_Manager-34A853?style=flat-square&logo=google-cloud)](https://cloud.google.com/secret-manager)
[![Docker](https://img.shields.io/badge/Container-PHP_8.2_Apache-2496ED?style=flat-square&logo=docker)](https://hub.docker.com)

A production-proven reference architecture for re-platforming legacy, stateful WordPress monoliths from traditional virtual machines (Compute Engine, Bitnami, AWS EC2) into a **stateless, autoscaling, zero-maintenance serverless infrastructure** on **Google Cloud Run (Gen2)**.

---

### The Engineering Challenge

Monolithic CMS platforms like WordPress present fundamental architectural friction when containerized for serverless runtimes:
1. **Stateless vs. Stateful Storage Conflict:** Serverless containers are ephemeral; local filesystem writes (e.g. `/wp-content/uploads/`) vanish when containers scale to zero or recycle.
2. **Cloud Run Payload Ceilings (32 MB Limit):** Google Cloud Run enforces a strict 32 MB response limit on HTTP/1 connections. Portfolios streaming raw 100MB–500MB video reels fail immediately unless media is offloaded.
3. **Database Connection Flooding:** Serverless container autoscaling can overwhelm relational databases (Cloud SQL MySQL) with rapid connection churn unless Unix socket proxies or connection poolers are leveraged.
4. **The Docker `VOLUME` Masking Trap:** The upstream `wordpress:apache` image defines `VOLUME /var/www/html`, which discards any code changes or themes copied during subsequent multi-stage build layers.

---

### Architectural Solution & Data Flow

```mermaid
flowchart TD
    Client["Client Browser / Visitor"] -->|"HTTPS Request"| CloudRun["Google Cloud Run (Gen2 Stateless Container)<br/>PHP 8.2 + Apache (Port 8080)"]
    
    subgraph "GCP Managed Infrastructure"
        CloudRun -->|"Unix Socket Proxy (:5432 / :3306)"| CloudSQL["Cloud SQL (MySQL 8.0)<br/>Private VPC / Socket Auth"]
        CloudRun -->|"Runtime Secret Injection"| SecretMgr["Google Cloud Secret Manager<br/>(DB Passwords, Auth Salts)"]
        CloudRun -->|"GCS FUSE Read-Write Mount<br/>(/var/www/wordpress/wp-content/uploads)"| GCSBucket["Cloud Storage Bucket (Media)<br/>gs://media-bucket"]
    end
    
    CloudRun -->|"302 Media Redirect (HTTP Range Support)"| Client
    Client -->|"Direct Fast Video / Asset Streaming"| GCSCDN["Google Cloud Storage Edge CDN"]
```

---

### Key Technical Innovations

#### 1. GCS FUSE Read-Write Volume Mounting
Using Cloud Run Gen2 second-generation execution environment, the GCS media bucket is mounted as a POSIX filesystem into `/var/www/wordpress/wp-content/uploads`:
```powershell
--add-volume="name=wp-uploads,type=cloud-storage,bucket=$MediaBucket,mount-options=uid=33;gid=33;file-mode=0664;dir-mode=0775;implicit-dirs" `
--add-volume-mount="volume=wp-uploads,mount-path=/var/www/wordpress/wp-content/uploads"
```
This enables the native WordPress Media Uploader (`/wp-admin`) to function without custom plugins or filesystem hackery.

#### 2. 302 Direct Media Redirects & HTTP Range Streaming
Cloud Run cannot stream responses greater than 32 MB over HTTP/1. Our custom `mu-plugins/cloudrun-gcs-media.php` and `.htaccess` rules automatically rewrite upload requests to direct `storage.googleapis.com` URLs with HTTP Range header support:
- Large 500MB+ client videos stream smoothly with seeking.
- Container bandwidth and memory consumption remain minimal.

#### 3. Bypassing the Dockerfile `VOLUME /var/www/html` Trap
The base image `wordpress:6.6-php8.2-apache` declares `VOLUME /var/www/html`, preventing persistent layer writes. This architecture installs WordPress into `/var/www/wordpress` and repoints Apache's `DocumentRoot` via `config/apache-vhost.conf`.

#### 4. Zero-Trust Credential Injection
Zero passwords or authentication keys are stored in code or container layers. All 8 WordPress auth salts and database credentials are injected at container startup via **Google Cloud Secret Manager**.

---

### Deployment Guide

#### Prerequisites
- Google Cloud SDK (`gcloud`) authenticated
- Cloud SQL MySQL 8.0 instance running
- GCS Media Bucket created with CORS enabled (`gcs-cors.json`)

#### Deployment Command
```powershell
.\deploy.ps1 `
  -Project "your-gcp-project" `
  -Region "us-east1" `
  -Service "serverless-wordpress" `
  -SqlInstance "your-gcp-project:us-east1:wp-db" `
  -MediaBucket "your-wp-media-bucket" `
  -ServiceAccount "wp-runner@your-gcp-project.iam.gserviceaccount.com"
```

---

<div align="center">
  <sub>Architected for resilience, enterprise security, and extreme cost optimization.</sub>
</div>
