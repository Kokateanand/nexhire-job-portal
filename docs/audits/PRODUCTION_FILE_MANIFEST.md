# NexHire — Production Release File Manifest

> **Release Package:** `production_release/` / `nexhire_deploy.zip`  
> **Application Release Version:** v2.0.2 (Architecture v2.2.4)  
> **Generated Date:** 2026-11-16  
> **Total Packaged Production Files:** 626 files  
> **Total Uncompressed File Size:** 8.43 MB (8,842,243 bytes)  
> **Compressed Archive Size (`nexhire_deploy.zip`):** 2.76 MB (2,889,822 bytes) | SHA-256: `50e1e7a327707b983d14e12243e835afae09d4d8402513d47d8669e6f88f36ba`  
> **Integrity Verification:** SHA-256 cryptographic hashes calculated for 100% of release files  

---

## 1. Release Inventory Summary by Subsystem

| Subsystem Category | Directory Path | File Count | Aggregate Size | Role / Function |
|---|---|:---:|:---:|---|
| **App Core & Middleware** | `app/` or root | **25** | 288.6 KB | Application bootstrap, router, container, session, security helpers |
| **App Controllers & Traits** | `app/` or root | **39** | 1,166.4 KB | HTTP request handlers and modular domain traits |
| **App Models** | `app/` or root | **10** | 81.6 KB | PDO parameterized entities and database interactions |
| **App Services & Adapters** | `app/` or root | **31** | 413.6 KB | Business logic, payment gateways, mailers, and AI adapters |
| **App Views** | `app/` or root | **136** | 2,894.4 KB | Blade / PHP UI presentation templates |
| **Database Schema & Migrations** | `app/` or root | **60** | 492.7 KB | Base 93-table schema and numbered SQL migrations |
| **Public Web Root & Assets** | `app/` or root | **198** | 2,686.1 KB | CSS stylesheets, JavaScript bundles, icons, SVG, images |
| **Vendor Production Packages** | `app/` or root | **82** | 493.5 KB | PHPMailer and Composer PSR-4 classmap autoloaders |
| **Cron Runners & Schedulers** | `app/` or root | **6** | 25.1 KB | Unified Hostinger cron runner and task dispatchers |
| **Configuration & Guides** | `app/` or root | **39** | 93.1 KB | Apache .htaccess, environment templates, and Hostinger guide |
| **TOTAL PRODUCTION RELEASE** | `production_release/` | **626** | **8.43 MB** | **Complete Zero-Garbage Production Build** |

---

## 2. Complete File Manifest with SHA-256 Integrity Hashes

### App Core & Middleware (25 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `app/Core/App.php` | 8,509 | `93dc84ee8f5ad82ff903275fad4f78db79147c7ed032c953776e5683c6d77463` |
| `app/Core/BackupManager.php` | 19,199 | `c098b0ae07464e472b1e13e1605d3c50b55ae47e9c70cba4d1505a0bcf3e0d75` |
| `app/Core/Cache.php` | 6,634 | `35aa63aaa8fb69237d655e8eeb22479399d8c4fb17c3d45e44d2ebfd396d6687` |
| `app/Core/CaptchaService.php` | 18,560 | `ec68e0c3ea87f02976f1551a4b5a6e75c1906c897c933cb6c2cc598e17ee3db4` |
| `app/Core/Container.php` | 6,005 | `8746b6c2739c4dec9d362231e3c2ade589335441e1067c32d7eec6a116543662` |
| `app/Core/Controller.php` | 30,798 | `982a5006630ba324b00f12f6ac35791eaee41ae441f3346480c53345d68fdb31` |
| `app/Core/Helpers/AiHelpers.php` | 6,353 | `870449b0b8075937793931134939dcf2104507582ed9612477e50de1f16c395f` |
| `app/Core/Helpers/SecurityHelpers.php` | 11,196 | `16f7f6dc7344af86e4443f56c626ceb9239b090011c9cf19f35f6e32be74e843` |
| `app/Core/Helpers/ViewHelpers.php` | 6,590 | `66aed427caff72beec835f98dbe508182989d2e0902476ec36b62eeebc076cd4` |
| `app/Core/HostingerCronService.php` | 11,522 | `b34262a266bed37841deb30eee37487e7474cf6d71c77f174325f7167f84cd8e` |
| `app/Core/JobAlertService.php` | 8,208 | `b1afb522752d9cb5f5b67623a7371d45570f16f3f72ffc5b33a72b31ce9eab58` |
| `app/Core/JobScraper.php` | 13,583 | `2f8f97f06a5d6dc295119731813b077b276eeae2b02507f13a22db28d7abeb71` |
| `app/Core/Lang.php` | 2,614 | `6291d9b0025d14b81f51c6b4feebc9a685615d8024a4011525b082d6b8c7794f` |
| `app/Core/LocationService.php` | 11,528 | `9893b63b46e23fc7e47644e012f1f4b5a2a45ac84cd2abc1bb60c5f92c7916f1` |
| `app/Core/Mailer.php` | 26,715 | `6f0b6c02eeedbe769810309f3f9e3ebf2d0d220db90f37136d7a2dc597e370c7` |
| `app/Core/Model.php` | 11,314 | `9efefb48c802425e3b820ca2a5fc7386175d54d043293e9a0cabeec481aa3901` |
| `app/Core/RateLimiter.php` | 7,233 | `8ccd0696fc02d7fc868f4b5db635e0f76c4cff6ce6d02422eb73a2d8d0d4f0d9` |
| `app/Core/RedisClient.php` | 6,528 | `e22faf7cbbd8752832ece88c70f292fdb3786e2e1c026a0ad2d63efd637eff34` |
| `app/Core/Router.php` | 20,257 | `4764172bb1075ca92509498f964107eb30b98402fb68dd68c5d940369f0f0d3d` |
| `app/Core/Session.php` | 13,065 | `99551ce323308ef58806c1d0579437e2683133e90d70f1581259622f31902d8d` |
| `app/Core/TwoFactorService.php` | 5,468 | `89a4708b6930b1696fd9223d1da6a1ee0255be2ef2252ad481e9c5a55b153008` |
| `app/Core/Validator.php` | 14,083 | `be9bb256f02e03d4527dc2c1ae5159a4f8f46448ab28bda60a9a8990a1457fb2` |
| `app/Core/cron_email_queue.php` | 218 | `a78711218c6c3c59bd78dc8cd799e71d1104ca73e966e45b675aac2ff1b90781` |
| `app/Core/helpers.php` | 28,992 | `9d1b2811190fa1d7427cc0decd2aa50f442dcbf6b1afb6e91ad1e6bf9cf4e7d9` |
| `app/Core/run_scraper.php` | 320 | `0fe4c818ba73130eecdb9005034addee82f4dbe4b15272a42a6853bc265c9cc4` |

### App Controllers & Traits (39 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `app/Controllers/AIController.php` | 58,735 | `00af649ac5eea553883dc975a47cbfa4bffb1e3ce97ce6a21511b2f346013456` |
| `app/Controllers/Admin/AdminBillingTrait.php` | 44,962 | `2b8d0346b1e43d6be33553c14fa07b39a6f703db1cd1b439472f0acf1db40b3e` |
| `app/Controllers/Admin/AdminCmsTrait.php` | 78,067 | `07804a10cde32bcfb724a05134d35e63066d81fc3f2d7f4282cc02dcc9f83a59` |
| `app/Controllers/Admin/AdminJobTrait.php` | 86,060 | `1ba1a47eb98c126b34e06f0135922530410c60213b1716ffd66e6c64040c22dc` |
| `app/Controllers/Admin/AdminSystemTrait.php` | 105,289 | `62ae2696c7f29a5488eef79227d117f5ef04ae55bb2b72d157feb1abe0f635e7` |
| `app/Controllers/Admin/AdminUserTrait.php` | 45,744 | `22ff16e8f4148fca128e6a9da350ebd9d22ca446f4834d64f122acd23a5f9efb` |
| `app/Controllers/AdminBillingController.php` | 360 | `e3623b4ccdc25017e33ce3dea640f6b23e77aea6785923532c6ba20cbbcb3cf7` |
| `app/Controllers/AdminCmsController.php` | 344 | `b645d21ca4471b8aa0f8f8868169b3a193e570ac8c2c5571b33f6ed29dac910c` |
| `app/Controllers/AdminController.php` | 5,999 | `9426d9d3e6bed62526b5f88964f713f62d769918a1cae459fd57dad0be36b7f2` |
| `app/Controllers/AdminJobController.php` | 349 | `969671b45f05a0d83bb1d76317bf601f6da2b38d51a1785da37aea878c9616d4` |
| `app/Controllers/AdminSystemController.php` | 374 | `7f0df36175b56399a2e4eadbc8ed16256ee37b1abc6c1379468b7f6d718a7fcf` |
| `app/Controllers/AdminUserController.php` | 360 | `5abda1bfc0bb8ed3d9587ddeeb62a1f9ae2418310c255738452489d424e10568` |
| `app/Controllers/AssessmentController.php` | 13,745 | `9ddd97a395e36d3993440194ec3d79f8dc9e76ac74bc2534958a55d0a47a5682` |
| `app/Controllers/Auth/PasswordRecoveryTrait.php` | 12,186 | `51b59b7c271e776af88f5e88812b5ee4f022d62fb4902b6fed1c869c166514c4` |
| `app/Controllers/Auth/RecruiterOnboardingTrait.php` | 20,725 | `5c971adfdd34b4fbb42b56365e946213ecf35cc7d9abbcfbe43adcb59b04b957` |
| `app/Controllers/AuthController.php` | 43,773 | `da4b942bc39dbd93ea894df95d6d86b4a3b402f500dee02570f64e1fbe1ecf39` |
| `app/Controllers/CMSController.php` | 5,923 | `e7896fa66fd7d66a249b436bf604bc4f22c593439eb8b0ea7c65043f3182c03d` |
| `app/Controllers/ChatbotController.php` | 36,983 | `a464147048d64c525d525b0ca081c64e84e76d9197ccbf6ffd5e96590e52bc6d` |
| `app/Controllers/CommunityController.php` | 10,629 | `adb35e011ca1a02b82061dbaa70a61b04b6b237a7a28096fae985f7ad47ec634` |
| `app/Controllers/DashboardController.php` | 552 | `9ba0b73f4edaa27cda0dda0f1980f553e12a734b87ca0eddd23e8f4992a4f7d9` |
| `app/Controllers/InterviewController.php` | 37,915 | `da1ecb171da9e8a47a74afcbc95e5bb136df4df278d9419383809950a77b0de0` |
| `app/Controllers/InterviewQuestionsController.php` | 9,148 | `67a5c9a78d3c183efbd51548d53ce07a457649790421d99c3107e76549e237f7` |
| `app/Controllers/JobController.php` | 24,848 | `26a38fc29bed3727a2dd46d11f7071f60972d76806443d383e0633be36b253c4` |
| `app/Controllers/JobSeeker/SeekerApplicationTrait.php` | 20,960 | `a392f1555f091cab0286a7a0b050862438648fc0f4cb26cfa7b8aff2a652fdb6` |
| `app/Controllers/JobSeeker/SeekerSettingsTrait.php` | 35,050 | `e67a5da88076cae0c926fb6b48ff178147da34c3c40a7b89df384b5b43e18ae6` |
| `app/Controllers/JobSeekerController.php` | 14,632 | `df2f0d1eba1c0cc859c5bd790ca50b707fd7303d1ef7eeb7c2f08de62ea13943` |
| `app/Controllers/LocationController.php` | 8,434 | `5dd1a92b347b6209ff270e2a80572ff9b33390a42af34533e1dff35a3f0fc32e` |
| `app/Controllers/MessageController.php` | 40,917 | `934b675710a644f1ee68f8bca18631ee8834e7bdd7613ba89c16e0a84f5218b7` |
| `app/Controllers/NotificationController.php` | 31,724 | `0711691fa2f26093b30fed3c64eda33584d52807ad192a341d649723e5a44880` |
| `app/Controllers/PageController.php` | 49,780 | `9073f18204facaa7978a3d1b4424e1bc632b2c96e7e6da9a3403f81e37ce338e` |
| `app/Controllers/PaymentWebhookController.php` | 40,259 | `41aa4449dc681d251d6effb206cc340d760c2cd982ad7970c300a60317f8f74c` |
| `app/Controllers/ProfileController.php` | 66,064 | `068b68102aed217e6a928b92fa4ac9406fccb789d011a94395b39b8acfcead0d` |
| `app/Controllers/Recruiter/RecruiterAdsTrait.php` | 23,134 | `3137dff180cc078da66d134f0a6464d05ae2a43519ab726843eb0e1b19c21f13` |
| `app/Controllers/Recruiter/RecruiterApplicantTrait.php` | 26,471 | `6a514ba6579ef457d8ab8ff53246bb9f84b20533556faf585b39f5a6f97d7cb1` |
| `app/Controllers/Recruiter/RecruiterBillingTrait.php` | 57,041 | `12d4eaa0efbb6f373650a07dce152bdd8c176d89596384b09960c09c984eac87` |
| `app/Controllers/Recruiter/RecruiterJobTrait.php` | 34,392 | `c4d7e0601b2d45a43490b4cc87be658df0add590c7888da34a111a65cea8ad61` |
| `app/Controllers/Recruiter/RecruiterProfileTrait.php` | 34,815 | `ca7aa5ac3149b82f4f82b1df114bd62e98220423a27ca141d8fb2c9eefa8a8a9` |
| `app/Controllers/RecruiterController.php` | 21,042 | `c99dd3088d79b86d814ef77655dc7562e9eb318424a349775f10cad2c904d813` |
| `app/Controllers/ToolsController.php` | 46,583 | `75eb27ca5a26c19e349c128379e0eec0b3558832213c2107efe47fa2e6f311d9` |

### App Models (10 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `app/Models/Application.php` | 12,067 | `e2d3926f7fb12003c74c7c20a316bc23b99bfe7ffa580a811abc320a69945eb0` |
| `app/Models/Category.php` | 1,266 | `016858560d4bcb6eb0dff6f015445685c23551a81fcc5abad36dd46126177ed8` |
| `app/Models/Company.php` | 5,632 | `cb25d7b51089cfbacfbb2100912da859a820ce5bcff559b34e6938dd0672d3db` |
| `app/Models/Job.php` | 20,360 | `a540ca1de71902b54ad60477161ed501de4ec6cc2d4f2757da7b343a3a0b7fba` |
| `app/Models/LoginAttempt.php` | 1,560 | `842ae76a2ca9d9eca1bef67689b556ed71db0a4e9d4310588eccf04495c0ad3a` |
| `app/Models/Notification.php` | 2,307 | `0fc18c22e5954ef33f7d5cd21aae163f5d40af6512acb7a0ade4c3485de0e7e2` |
| `app/Models/OTP.php` | 5,216 | `e2551ff11fe8c828c937d24eae2ea20871307b25c7f56951227d6ba2de9ded28` |
| `app/Models/Profile.php` | 22,689 | `0422980eb238dd430e1ac0a89b68b5594466b0f35afc05b02dccebc5dbc0b706` |
| `app/Models/SavedJob.php` | 2,170 | `824e7a6b20eec9a1aee2417a5e0cb547fe18217b6fbcc425f1e3d27b9b1e80e3` |
| `app/Models/User.php` | 10,297 | `e3448f12a43af3aa547c48fcb0e6048ab0478c42af1395b18da3c7d7a108627f` |

### App Services & Adapters (31 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `app/Services/AIGenerationService.php` | 8,657 | `8290df0872a84dfacbbb3ae95af2aa1fe4428112a34cbfa05fb86637e6d28dac` |
| `app/Services/AdMarketplaceService.php` | 72,973 | `362e0904cbf724b9452d27397185d7ea96cecad24ffc9cad592883d7a4ac511e` |
| `app/Services/AdTargetingService.php` | 3,373 | `c839d497032dcd84a6b2a422808ba1fc2a011f3dae2a5207371de52899746fe5` |
| `app/Services/Adapters/ArrayMailer.php` | 2,107 | `c8141f606986a0f39c6cbb5e617b0befdae0684e2188777c13bc753e2abe5c51` |
| `app/Services/Adapters/GeminiAIService.php` | 3,554 | `905a6cb110b0f828c093beab95e5b94556891579ef17fbef38168fe671df01f8` |
| `app/Services/Adapters/MockAIService.php` | 2,373 | `93db6131ba34025ac5a0d2f2c06ef217d52f197c09253ab8bf74b8f3f88835b8` |
| `app/Services/Adapters/MockPaymentGateway.php` | 3,266 | `b04af46a96c0367625af8921eceababbf790f104b317abf362d1380330ce3efb` |
| `app/Services/Adapters/PhpMailerAdapter.php` | 1,274 | `cd4d52f2d21e856bdf7fac7d2b7ef1a0a2736b588a003d500274d0c3f0c5ccce` |
| `app/Services/Adapters/RazorpayGatewayAdapter.php` | 5,287 | `4c83397c42857fbbd6750c3ce2118ec2dfc42abb730f504ab6aa83eaa0c80ed5` |
| `app/Services/AdminScopeService.php` | 10,789 | `b138faf857e2b977246625ae7bf5c77acf5aad93f5323cb3f0d07f02187bb581` |
| `app/Services/AiService.php` | 4,386 | `dca6a2533d4af2654f3f47e3b047b83e778be6805efa7908974afb2151186138` |
| `app/Services/ApplicationService.php` | 34,217 | `4f30d2fb7e6fa479699e0a1bbfc29fa9e9fd45d06fb2ad1a9702501e1b60ef94` |
| `app/Services/CandidateProfileService.php` | 20,855 | `309df5f0276023f60263133f3aaa2f598242d3aad75dcc4f5fcecb42025306d9` |
| `app/Services/DocumentParserService.php` | 25,931 | `00b3248f48cca0190367077f0b5ca9483bb0eb2159412c98796294e5e6e5ce60` |
| `app/Services/EmailService.php` | 6,203 | `bb3e1871402121b976667351ef06f4b959bc66bb121849d919d632050f4d3228` |
| `app/Services/FileManager.php` | 10,143 | `2772ff3e8f52e53d522f20e6a4e9f5cd98fa93cb9921744d3cbf3b984045ba54` |
| `app/Services/FileUploadService.php` | 2,628 | `e5fbc0476ebc5b668db754cfb19612a31a73437ed464ae8428fe87eb0fd9d112` |
| `app/Services/FraudReportService.php` | 13,629 | `8f67ae652b76e2868b2f7d134c7cb392434bef3bb1127ff789fe98898267e44a` |
| `app/Services/InterviewService.php` | 32,882 | `9bd982dbd9d300f8285e62cee815fd86cd3c30cc508da19a38be3a5f0d0169d1` |
| `app/Services/JobExpirationService.php` | 3,974 | `548fdafc2b46f85a025705bc12ce40f511ea75ac54ac8e8b64a562a5ef88e84e` |
| `app/Services/JobIngestionService.php` | 15,622 | `83a8f728f64160d07783b846a2f50f3c285784c3b2fe8506316cec5676004a73` |
| `app/Services/JobMatchService.php` | 15,989 | `225094a2dd77ada250a7533366cb962e2c519772b5db9bb702a8b22130fc3490` |
| `app/Services/KycService.php` | 20,600 | `324aac81ad8c652bd08ef31805355e79af7d5c1fc0d1c7f65027e15ee8d84994` |
| `app/Services/NotificationService.php` | 3,146 | `dcc9401f7171f56ea285ccc2cf19256cd3705f35ff6cdbe10c715c80ed946c0c` |
| `app/Services/PaymentService.php` | 6,757 | `aacf14ad85d41aa3ce3a8340640b7924e4e6ec031b7b90d4d9305403c3f4d2ae` |
| `app/Services/ProfileViewService.php` | 4,992 | `da87938b4bb365289db75631e08f375447f9017ee5f9584aff035d667e423dda` |
| `app/Services/RecruiterProfileService.php` | 17,009 | `be0282119dc7d69c27f9a3c9a4fbfeb3e1ef947e040ce1d6e339a6192da94c6b` |
| `app/Services/RecruiterSubscriptionService.php` | 9,483 | `5e8b828f23a6d0525a9010ad7c8c4acd6d275a77d29eac9ff605046720518950` |
| `app/Services/ResumeParserService.php` | 54,694 | `cae9db5449394be98d9070a5963cfe5187be945788ac4007034dfb78d4d21a66` |
| `app/Services/SubscriptionService.php` | 4,758 | `1258a2242dd81302f1935dd4358a35640cbbff04ec2c17c3067b8d614af7eea8` |
| `app/Services/TrustSafetyScanner.php` | 1,929 | `00755b0dd50b9e4975b6f2e9660a381bf447b95a398fc53fffe25e32ed63f49e` |

### App Views (136 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `app/Views/admin/activity-log.php` | 16,859 | `0177da8bf473344a19411076acb860caeb95a363f34ca0445dca9a2d275fbbe7` |
| `app/Views/admin/ads.php` | 92,393 | `2fc797bba3cb8c01386a67b2b657b74d833c3d05bdf2fd6967a6c7485fd78952` |
| `app/Views/admin/bulk-import-batch.php` | 10,392 | `a8a9c9a6a036be74067c20371bdd0ffb6830f7021238649f6b879204d2583bd1` |
| `app/Views/admin/bulk-import.php` | 11,265 | `a639cca7afc2a2bf2a6fbc3fe7525cc9f13ccef1d2a61926542b6c7895f30c93` |
| `app/Views/admin/categories.php` | 7,124 | `67f7ced057e48c52c276c319cafd501c564238e8592d8210e9867788998fa089` |
| `app/Views/admin/chatbot-feedback.php` | 12,230 | `7de413b0ba314a23f89f6c8cc1b8584bd33f58fe357e42b1bc90b34f00d4752b` |
| `app/Views/admin/cms/blogs_categories.php` | 4,087 | `a7832f30516cb01406b20ad14aca222787f3e7dc868e83cd47a960cfdddf2a7a` |
| `app/Views/admin/cms/blogs_create.php` | 35,147 | `bf4cb416cd8e757b07ebd9d8ab88c77e1502e2aa63752fffdf8ca0a0cee588ac` |
| `app/Views/admin/cms/blogs_index.php` | 5,829 | `7fd010572843af464eb9e33b89ccabdf73809c888515a405666a293f60829a03` |
| `app/Views/admin/cms/faqs_categories.php` | 4,077 | `6af64b9b06c43c19b0d831fb234cc53e02fb069600e2655309c77576a26cdac9` |
| `app/Views/admin/cms/faqs_create.php` | 5,268 | `a25726a187020f959ca37f2a61927e472cb8b43c1075ea4a3549e63f84f76397` |
| `app/Views/admin/cms/faqs_index.php` | 9,214 | `2941f4ee5cad5f101634af3e545015887b40a2f98cd34e6e0ac9bf057734291e` |
| `app/Views/admin/communities.php` | 18,921 | `f7853b2186c4e80fb4bcce477f0affbc9cfa65766466dedb37fb8105cdf7abc7` |
| `app/Views/admin/companies.php` | 53,480 | `a377021462396f767832ae705a55dc5517c878420836cb3c56aa5e47ec45762c` |
| `app/Views/admin/contact-messages.php` | 17,164 | `baa9294396f91d8078810c85a3693fc9360f374c4b1bcdd9765bdc8638fa0fe7` |
| `app/Views/admin/dashboard.php` | 24,996 | `0d2867b04e2fe41f2834874153af056875817f7fcf44681f569e935bb63808e2` |
| `app/Views/admin/email-queue.php` | 117,072 | `21b9c5bfb50ee42048187bf58dcf9652472b0b75afd2c9ddcef026e7097a99ed` |
| `app/Views/admin/fraud-reports.php` | 8,210 | `e9900ee85c9137e6a3cda366c68442fecd77190629dcd0c94063b2f2bc39c0e9` |
| `app/Views/admin/hiring-reports.php` | 10,584 | `b9d4e2908605c60544a43c5a2e5074bfd96c7683458dd44db0ac05e2f5a5e495` |
| `app/Views/admin/interview-questions.php` | 11,238 | `20d37bda171189a925abb03026e6c564ebe007d8873d57cb486b7f3f4e825c64` |
| `app/Views/admin/job-alerts.php` | 3,055 | `4dbfb9dea08bc748a9622fdadf2416e01171f65077181817fcf80f90e836f6b8` |
| `app/Views/admin/jobs.php` | 24,932 | `41f9021690dc3bbca3e4b9b68169b48b6f6e1d60f508d1fa8be4ebca6fcbb93c` |
| `app/Views/admin/locations.php` | 54,456 | `eb445c92567415aea248d4e9ac22836afad2d50e3060e9f963b4c23b70a957c1` |
| `app/Views/admin/maintenance.php` | 68,153 | `c77af0ceb15150acc8c98a939b538711bf8aea6ea2f47c5e3ec1b232c02503ca` |
| `app/Views/admin/media.php` | 56,573 | `2f4b427aba80212edafe000fc2e656a60c78a2f6d41f79a516157d674c2a73e3` |
| `app/Views/admin/menus.php` | 22,558 | `3ec918be929d42b7f6a6f1a744091a534db6dffea1e9d5391a95d725c2ad1c57` |
| `app/Views/admin/messages-monitor.php` | 2,343 | `f51ba8c1849a495531b6825c7620a33394828e66fec9e83291e1047be40c545d` |
| `app/Views/admin/post-job.php` | 24,014 | `4307b1e3643b07e7d934ea2f0462ff2561813b48df424f4f204492fe7eeab83e` |
| `app/Views/admin/profile.php` | 14,953 | `e08153588c78f67612891190d6fffd6c80f2718ba191981965468a7f2b794415` |
| `app/Views/admin/reports.php` | 20,566 | `ace4b704bc07c74de6b966371d1406b9618a9bcb4ac6ec82b39f8faab78ef019` |
| `app/Views/admin/reviews.php` | 5,084 | `ac618466b607879b9296196ab7a9cf7bd4745369f964898d0b22e40f32981946` |
| `app/Views/admin/scrapers.php` | 10,449 | `2893819baca4a9ec5226763a7fba5e9f1c63708accd6df3f0ab7167e65dc9f39` |
| `app/Views/admin/security.php` | 15,113 | `6201bd924329d7f435050921d86592647985740cf80b982e14837f0aa7acb8a8` |
| `app/Views/admin/seo.php` | 9,564 | `ab3033ac60481b6e3f69e5fa3addef815defcb299277bc433a74fbc32d87f0c5` |
| `app/Views/admin/settings.php` | 10,631 | `58b17ef043d035d2d283fdd0aa7b28f612c083e1a580761d323f573d027ff5d9` |
| `app/Views/admin/subscriptions.php` | 62,732 | `0d11f45570bec024c1c28656f1d843f38f9be2a709a0c5ae1a6ce488d8ec7d3f` |
| `app/Views/admin/updates.php` | 13,161 | `3ce34517cb7fbb2d1a1236947758327fa051c76fce914e8ae3c36f283e74af09` |
| `app/Views/admin/user-detail.php` | 16,844 | `42bc1de3cdf89dfa209062af1ea7b93520711158d07eda717f82b3c0a32017f7` |
| `app/Views/admin/users.php` | 11,956 | `49084ce93f635e78737ab370cd06f18fbe1a9646e8cd01f6f665f1cfb60bc9c4` |
| `app/Views/auth/admin-login.php` | 7,733 | `c7be1c6e6cbb88e41538e14384440ed625cc6a179772932a379e3b2d126ff62f` |
| `app/Views/auth/forgot-password.php` | 2,288 | `9a45ece6b5fced474b1f475ed4c0530904c264cc8f507917b3fc4a271f77ce33` |
| `app/Views/auth/login.php` | 7,884 | `a2af77896c181b6fea95510a4c129d67ddcfe31c13be31032e24b71c7918b689` |
| `app/Views/auth/logout-confirm.php` | 1,026 | `959dd7824f0d219b41d8cf36698b273fa54a5be1247a8bfafea1cb9e75b0eb23` |
| `app/Views/auth/otp-verify.php` | 2,727 | `1740fc7905d22fc6b3a4ff5feeb416d0f1857a676cbd76f2da09ed9791a3cf30` |
| `app/Views/auth/register-recruiter-step2.php` | 18,686 | `ac90cdcdb964ab2d3298edeafd537c214b194cb97bd11d37c658c0e5e6383d9b` |
| `app/Views/auth/register-recruiter.php` | 13,252 | `9bda43d849f9d4a6827d6f25be7cabd897870c1532552972b827192005fe3825` |
| `app/Views/auth/register.php` | 12,124 | `a310082ef6a81779a5958056132f26bf67d497562a620dc4da70b9e15b45f792` |
| `app/Views/auth/reset-password.php` | 3,710 | `99bc27ba18da79e348d38487630685dfb06b3b0d249d113c4a8a02f91e12dd9a` |
| `app/Views/auth/two-factor.php` | 1,636 | `39ec9b344613bf990cf122dcc3eeec23d0d56b705578ecbc41629333ce62d2cc` |
| `app/Views/auth/verify-account.php` | 13,674 | `75fc8e0af3c8cab9d1abb99fb0c4932c75ecd0cf7dd14158e16e9c00da76c2c8` |
| `app/Views/components/location-selector.php` | 27,998 | `4e947c89e226024daa4a7ec824fa99fe6bc46286420425f069b5c4ec3c6be6a0` |
| `app/Views/components/notification-dropdown.php` | 29,761 | `2cf666c742c06a814d388a270894a4753e6bc7ce05f3ceb3256f89fe03930245` |
| `app/Views/errors/403.php` | 10,699 | `39a0875a521f7f302532738d6ef1a10958dfccbb88c662644f0402c055ac9150` |
| `app/Views/errors/404.php` | 823 | `91240f9edd41e52a4cdf0dfcd9f5d22b152a0064b3c16726d3a49496affa8403` |
| `app/Views/errors/500.php` | 4,835 | `40746315bb8ec835cbf7d7878d78434b55683a20bf4c8958b9ff1057e9e46f16` |
| `app/Views/interview/ended.php` | 6,881 | `cd130359add34d40214c653c473e7e4adb687bd387fc44ad14d908552c87108d` |
| `app/Views/interview/room.php` | 136,575 | `636f3f2e2ce33adac2c2a7edf1b82cfe73fdc9dd50ad6ef07ef9d1a0c3c81e90` |
| `app/Views/jobs/details.php` | 109,199 | `9cc83cc003c5a99849ecfa2ef75e20dc39a77039f0671883416f58c0f4325393` |
| `app/Views/jobs/search.php` | 65,319 | `29c18b457377bfa7f9bbaf3af7323e1aecd0a9facdb49a0d29961ef2ee119098` |
| `app/Views/jobseeker/ai-tailor-wizard.php` | 23,300 | `5bc8ec8989190f009c342e9ceb159e3e36163144c9d15da0e836dc1ac3699c8c` |
| `app/Views/jobseeker/ai-tools.php` | 24,081 | `8f1adab12dff338f81bef64512a205219cdc92fe5e635f7fc8472322f8c61584` |
| `app/Views/jobseeker/applications.php` | 21,425 | `e3c2ca636aeaa9688bbd283f41618b1b54dd3efde00cdc65333995d7d61a3f21` |
| `app/Views/jobseeker/assessment-result.php` | 3,864 | `da618c89519ca4e725311f3ebe2f7ebc42f63cf975bf140e2d3317f54e73419b` |
| `app/Views/jobseeker/assessments.php` | 5,142 | `5b7341f8dc4083005565b001fd9ece666b6566b649a6d974e38ecd996945b875` |
| `app/Views/jobseeker/blocked-companies.php` | 2,728 | `04734638af1e733cebeaaf557139603d6bf075fd9832987f0cb09f152a3ae627` |
| `app/Views/jobseeker/boost-checkout.php` | 7,863 | `81952d044cb186f3ea8ea528ab7414f594190a33b125b4b4e4ff0010f820d9ba` |
| `app/Views/jobseeker/boost-profile.php` | 10,462 | `bd1ea2f3b2800e61f298070ae8a78d10a0503da827c3e9fcda5f7b689f117fcc` |
| `app/Views/jobseeker/dashboard.php` | 55,285 | `0b1ab1a1fd33c8139edfb740a6207ef1d18b11b26f97be514aa96bcdfa83196a` |
| `app/Views/jobseeker/fraud-reports.php` | 11,186 | `e5ac453ef5b722928c28449ecff0da87afcffcc884c389f8c565e19be97ccb38` |
| `app/Views/jobseeker/interviews.php` | 15,784 | `ee55814788b969e2885d767cf3d4901e85bfd805f0bc4cbc2a84cba3be3f8348` |
| `app/Views/jobseeker/job-alerts.php` | 41,530 | `0c10da24c0be75c2b18f4e0b8ebc46436fafe69bc14d18720375343c29e29079` |
| `app/Views/jobseeker/preferences.php` | 51,070 | `8eaa68b083a72c865c4b86eeb64c724712b4fde374e1e5e5376df2fefc83a641` |
| `app/Views/jobseeker/profile-views.php` | 2,738 | `b1a70b9425b8081351efa96941651a40264ff8658176d2461c49701b4546a73e` |
| `app/Views/jobseeker/profile.php` | 93,979 | `29945494029da89ccb7592a997967a8c79886115db6657c0e33bc1d2c5d81808` |
| `app/Views/jobseeker/resume-builder.php` | 32,665 | `a4b3d177e1b9790d2266285b4fbd7380ede46bee8359e68129e4b29609c796cf` |
| `app/Views/jobseeker/saved-jobs.php` | 7,909 | `eacce2d6b9fc5e06cb2b089f4cb70e3350b4f500a35ecbf4557d97b747e0122f` |
| `app/Views/jobseeker/settings.php` | 7,689 | `374ef49ac4d52bfc4977458ba039385292b7fe3e7413fa0d4944cf209436ef1d` |
| `app/Views/jobseeker/take-assessment.php` | 6,282 | `ebf7ff43b54995437a068671402a78bb871f9c5e4c2d22720e2a44d0ecacb68b` |
| `app/Views/layouts/auth.php` | 4,483 | `47558b15fec91dd72f216fc694db991f1a2120f8921383dad4023f8fc07f1d73` |
| `app/Views/layouts/dashboard.php` | 29,748 | `b5e47c6aac2c1e6f2e6908aef16ce1203bcba3c7aae0c9deeead6adec090bc84` |
| `app/Views/layouts/main.php` | 26,042 | `16f56e28391551f2be50e1aaa64e9779e6ae56f34d5ae3bfd90166e3ea2fa558` |
| `app/Views/notifications/index.php` | 4,223 | `67c5ada899c8f86ba4ccfc7799ae7c672b56423526fb732ceea877d83e7f1d24` |
| `app/Views/pages/about.php` | 4,296 | `a775905561e366bd517944a7a36e5648c228d156ce8a015139ba67c0097275a1` |
| `app/Views/pages/blog-detail.php` | 18,302 | `13960eeb921e2ea72ad7cb6438c381beab38575ef19ac49c91452f98ae5cc7e5` |
| `app/Views/pages/blogs.php` | 10,678 | `3d4b974a23e9bc5c51c1f3f056d07946851fd0007acdf4a1d7aad51335e23ea2` |
| `app/Views/pages/communities.php` | 4,874 | `b8c7fa688a07f29c998478aa7f2134243243b7c6ccbe9ccc81ceac16110f48a5` |
| `app/Views/pages/community-detail.php` | 11,312 | `984c8c02482ce97d6b75f8cb8603063e9bcd4ed30e6a59e5e7694a8056b4ca98` |
| `app/Views/pages/community-post.php` | 4,923 | `1ba8e6f4a295618f54bac414d9140db05f2a2b53491514fe363faa68607f2e7c` |
| `app/Views/pages/companies.php` | 5,541 | `9994447bbeafb9d654f57a152d192f7d2c0b7a2072c638bc387015e6224ae1fc` |
| `app/Views/pages/company-detail.php` | 24,582 | `b2bd025e235f677d44dc78109890ec611c9d147432513e3ba7777f05acb7c8c1` |
| `app/Views/pages/contact.php` | 24,506 | `1f04dd2807b5bde8d68ce81fedc2575dc6bf180490ebe0b54d48184aedb298c5` |
| `app/Views/pages/faqs.php` | 5,024 | `caff63cd69ce7848dae5e89227538d3a36f2be58320b2f5070b7bca3edec0e4b` |
| `app/Views/pages/govt-jobs.php` | 3,765 | `69ee8e7ad855b12a423d69691a3a8b267be5d4fe09c6d4711631427617b2ac03` |
| `app/Views/pages/home.php` | 48,475 | `097093ddd0c396de1a20d1a4b4d9444e5d1c8db14280c87aa1511c6cf7bacf74` |
| `app/Views/pages/internships.php` | 4,572 | `af194950696e6389e1c390f6163a6a0cccc017bfda575f3289a6ede63f2b314c` |
| `app/Views/pages/interview-questions-company.php` | 15,869 | `9376294e1511d546e5d6926a6f68759fcc6c516d6d0b6b754ac097619d01f78c` |
| `app/Views/pages/interview-questions.php` | 17,633 | `7c5b0765b2988ac4916e54148f9fe0c441cdfd1ca55b694bb03768e0b9d2fe4f` |
| `app/Views/pages/pricing.php` | 12,327 | `377b772088f877865ee5de5d2148de5aade77b56eb6a709f49940e76aa72a186` |
| `app/Views/pages/privacy.php` | 5,198 | `47493b38f1289a20f1d6661badbddf04a9e5c56fedcd3c7eda7866b3ab869930` |
| `app/Views/pages/salary-insights.php` | 35,995 | `3d95368c8b38ae4cd65090180dc478d30ecfc82223c926c31e96bdca70f18a1d` |
| `app/Views/pages/terms.php` | 4,697 | `88d8690698ae13895b00e5bbbf87b6686987ca94cbbd110dc7be83003f9fa6b3` |
| `app/Views/pages/tools/age-calculator.php` | 13,154 | `f5191dc1d7fd24d78ce71fe7b0a91c3f161b150c828deba393061f3b79fa2607` |
| `app/Views/pages/tools/image-compress.php` | 25,091 | `ca134d0d1d6d465b62f8760d98b81f4d3b0cdcc23597cc5ae7a0c8039b91e45e` |
| `app/Views/pages/tools/index.php` | 7,227 | `7d93a56336efee0907c9fd937d9e071505daf03637c6152878ac765787c10235` |
| `app/Views/pages/tools/linkedin-optimizer.php` | 11,974 | `7b76c5db9ad81ebb199eafc71761a7932cc166e293c710c7246cac8a4baccadd` |
| `app/Views/pages/tools/mock-interview.php` | 35,438 | `e3a38e75abfdd4c0a4012dcfa781e3b2ffcdff2fb371ea58d2bb105c40ab70b3` |
| `app/Views/pages/tools/pdf-compress.php` | 32,316 | `b4d9b43bce31ce08080822637a781500de673c13004500ae4f49fb042428505a` |
| `app/Views/pages/tools/resume-checker.php` | 29,997 | `a4a28c055cc5747bd9e65e99041d951de2af04de5b13cb178aef6fc419230a40` |
| `app/Views/pages/tools/typing-test.php` | 34,977 | `56af755c501990e8859135fcbc74bb7a67a37aebc3662d20e001dd65acc101a5` |
| `app/Views/recruiter/ads/analytics.php` | 37,200 | `630f20f76371c873155d491809a37f22ca0dfb840ded502349b24e3a51fe042a` |
| `app/Views/recruiter/ads/checkout.php` | 17,076 | `02de44a476e90ec45331e8096ab9f7c8541c6af16fc347f38e3c755adca5229e` |
| `app/Views/recruiter/ads/index.php` | 21,957 | `04b8bb4b6b62c250a6422920f34497a3399a5ea84e0522dc37b1122fa5094e1a` |
| `app/Views/recruiter/ads/invoice.php` | 10,855 | `3fe6d08dc7066f61a057ecf37042caa5121597d6ea515cde2fa72a09ec1cad66` |
| `app/Views/recruiter/ads/promote.php` | 27,946 | `6e17c8ae06739161f9164d7b9d38751cacd517298ddd7dea4c59a515d3e5a9f9` |
| `app/Views/recruiter/analytics.php` | 8,896 | `f5426b4104e89267e35fa6e274d36528780591e30b103ea4045b70c506257839` |
| `app/Views/recruiter/applicants.php` | 51,490 | `a63dba91d36176b2b53a7bf77c324b0790c271453026f06c24d38ed459114547` |
| `app/Views/recruiter/applications_kanban.php` | 63,250 | `b59f75c25f5854bf90d8960dfa8186971c0d8b91e3f4fdef7afb2ded5de67f36` |
| `app/Views/recruiter/approval.php` | 27,493 | `493b46bbc7df2f594a3a0b8c427dce6cea41ba8c251dd5fbb6615c758d4e4bf9` |
| `app/Views/recruiter/billing.php` | 25,523 | `3cbac5be2467372a46821acfe7c1027baf30394cca793f350327976284ccbba4` |
| `app/Views/recruiter/candidate-profile.php` | 28,398 | `08fdd68b284e7e69fe80703b19813c28c8da84f65a5ac055cd5d34eda3a0a662` |
| `app/Views/recruiter/checkout.php` | 13,635 | `0d0805d7fd93dd104471ccb7e3729c269463617bc066b430e06686db608cf9e4` |
| `app/Views/recruiter/company-profile.php` | 26,022 | `9fd283b11b2b3b42b69a0b147df45e65fdb9c10e33dcc6baa0988c73b58a2b02` |
| `app/Views/recruiter/dashboard.php` | 30,082 | `626e389b5133b91ede94062f097217926e7834f5fd44c735ae1fbbea7f279b2b` |
| `app/Views/recruiter/interviews.php` | 19,509 | `b3f8fd7dca393161143bd7cd9101a67aa9c2b93dab6e58e10da8f4a5498393a1` |
| `app/Views/recruiter/manage-jobs.php` | 10,489 | `c6468025237f59d1b079e2c76bdb8abd649ae6ef4e95e176dd22e4688c875fda` |
| `app/Views/recruiter/plans.php` | 30,802 | `936887a76667bfa05ebd2a8aeb5812758e0acd87811100715a42f0350c348f18` |
| `app/Views/recruiter/post-job.php` | 41,303 | `6c85852b1b7fe1ef806a1b7bd6e28ecd4ff1da1336322cd6bfb3710fb81cca41` |
| `app/Views/recruiter/profile.php` | 18,904 | `7c9fb2a024bcd3f0bcd30d926ea8df09615c7fb57fb5a5f3bc4cf8dfa405df86` |
| `app/Views/recruiter/settings.php` | 11,125 | `44daee518f72548dec5160657e4e3ca588a61e439ef3a03193b5827489bf56d4` |
| `app/Views/recruiter/talent-search.php` | 9,843 | `4bcf70d3647b22e28b9a9efa3c550e3fe3d79b9666b2dcf010b50b355a77a585` |
| `app/Views/shared/auth_prompt_modal.php` | 5,070 | `e16c3e708381c80ee1205087c821c750325f2c97fe5dcefd00222803c5fce5f3` |
| `app/Views/shared/chatbot.php` | 32,465 | `72b2908cc94ba75c67c67596d3df3c9df9772de67e57122bfbd83939cab1d7d0` |
| `app/Views/shared/cookie_consent.php` | 5,701 | `659d82d6029c72cc8069e80984cae54384b66a3575f6fa57259da61a5b223fc2` |
| `app/Views/shared/messages.php` | 25,380 | `a8abf5ea46ee397602005313cc80f6e895ae3ae470cc1a2113a65e66f669b4e8` |
| `app/Views/shared/support_modal.php` | 9,732 | `37c2de9145645945259b8f62e1d02dcbe292b5332bad2a00b61e92ba95bef2a0` |
| `app/Views/shared/tailor_modal.php` | 12,006 | `554f0bf38bb3a9e4a9730f3770e1623de51eb7e0a453edb8f24176d39eb0ce4f` |

### Database Schema & Migrations (60 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `database/hostinger_ready_database.sql` | 104,171 | `666f58ddb974c090858c54c032255176b4b887a2c3c359901f68ad6b81892a7d` |
| `database/migrate.php` | 11,703 | `40e74997d8c5ec0f601750456cf408342e70ba3b47c52d79002fb04150b63978` |
| `database/migrations/2026_08_13_001_hiring_lifecycle.php` | 7,867 | `b674794f8efc39bd741b680a2a56de5179daefbe32bd3a11d354ce67ec4b3405` |
| `database/migrations/2026_08_14_001_production_hardening.php` | 2,597 | `37117696a5721156e18a1f6048a1c10f498d4601c31a6f01e94c6c309eecf91a` |
| `database/migrations/2026_09_08_001_core_schema_and_performance_indexes.php` | 2,457 | `76d1cbc56e03c26db5671ae4db5978864d26bdf670a861eafe25bfd8eb3b6b7f` |
| `database/migrations/2026_09_10_001_consolidate_fulltext_and_remove_legacy_locations.php` | 2,238 | `e8258a7ec6bf36f4406f05eaf762df65c4f324b7c29ed8a31140ce3eda0cddc9` |
| `database/migrations/2026_09_11_001_add_integrity_foreign_keys.php` | 5,965 | `197683f68cfb9f2c428e549240ac026a8acbdaa48e4af5d9220536b03001cecb` |
| `database/migrations/2026_09_11_002_add_payments_unique_transaction_id.php` | 1,434 | `44914bd5c05efbe22cee00764640deb4fb1c0898aac6ed227fc09fb651c57056` |
| `database/migrations/2026_09_11_003_database_integrity_and_indexes.php` | 21,975 | `10205461df0c26e919bb5c75813d2b54218b6a7ad7a7763ba04f3d96d3c963d3` |
| `database/migrations/2026_09_11_004_performance_indexes.php` | 3,459 | `2dec3ac272701fbd0dcb8dc0c2745676c6979e17c27af1bf5ec6856881611c37` |
| `database/migrations/2026_09_11_005_data_integrity_and_foreign_keys.php` | 17,103 | `3d61d3b19020ea73936f813cbe68e9bb93ff17169096120910943b4885eb8b1e` |
| `database/migrations/2026_09_11_006_schema_and_data_integrity_fixes.php` | 12,112 | `ca8c177ab4e56f5457b778f7e90a092d6d91cde29673027469e0fea3db795ab4` |
| `database/migrations/2026_09_12_007_performance_and_scalability_indexes.php` | 4,514 | `d7e330cdfd047f581029d1e52c16f06e89d4e7cf1e0b691a481aeaf7a3f3c1c0` |
| `database/migrations/2026_09_12_008_performance_remaining_indexes.php` | 7,236 | `180a49c0d593e68b51cc0465f9c653604bc40d38b3b0ce0ec06e9bc3977e1395` |
| `database/migrations/2026_09_12_009_add_banned_to_user_status.php` | 572 | `0b3ec7fb9b57299851c27e8414b40f914830a6a912f1a95d3e9a3d6bb5148e24` |
| `database/migrations/2026_09_13_010_add_impressions_count_to_ads.php` | 705 | `8b925e7455d7fbdd1e4f1f5c69bd4cc176958c105068250aef52ce487946aec8` |
| `database/migrations/2026_09_14_001_flow_hardening_and_fraud_protection.php` | 6,557 | `79cee8c9041ade260cada0975b49ac529623bfa231bf32ef7c36408f4ffa23bd` |
| `database/migrations/2026_09_14_002_job_rejection_tracking.php` | 1,117 | `46a1efe897d161e0b7acbbcf8def383433ec98e9ec0ff611707cdd280c8ccca2` |
| `database/migrations/2026_09_14_003_self_service_ads_marketplace.php` | 6,238 | `5e49052b3c4eb68859b29f0a5932a5319eb62020bf1ea5d1ed625759c55d18ab` |
| `database/migrations/2026_09_14_004_advertising_marketplace_complete.php` | 8,878 | `4383dcd3ad5301b89b9248fc586e571ca67371711d1bc8a15a14f3e3cdf59abf` |
| `database/migrations/2026_09_14_005_ad_status_history.php` | 1,083 | `9d53d3aee9b6d3d8870162ccfa60f622d2e19654d021a88f48588af793b030fa` |
| `database/migrations/2026_09_14_006_navigation_map_sync.php` | 5,451 | `be903efc2d83345bed4737568b70ed127fa1df62e441777387ac5d1c1fe72c17` |
| `database/migrations/2026_09_14_007_recruiter_employer_management_system.php` | 5,124 | `384c4734b19142dbc72cd7090a10141562ef2fba6cd6c96ab01b07e12ab2816b` |
| `database/migrations/2026_09_14_008_jobseeker_complete_profile_system.php` | 7,130 | `de2730cd369ad444ca6fb868748e3966c91f51602b5ba417dfe1512108291ae8` |
| `database/migrations/2026_09_16_001_performance_composite_indexes.php` | 3,394 | `9f483a089813367d0b0d11bad4784b5a77fea0abbbb996c1fcd3e43daaec922e` |
| `database/migrations/add_notification_preferences.php` | 648 | `29bf1c477d877c5d3c7e44dfdf75bafa2e1cce9086528a58c3585fd30137fa35` |
| `database/migrations/migrate_add_job_benefits.php` | 1,038 | `2f602053d2b9ea827a23152c010d7f3c8ccb606bfa4315404fb5710269ebfb66` |
| `database/migrations/migrate_add_missing_foreign_indexes.php` | 3,428 | `e0231bba2f9ac11f196d8090ca77e2d2d1c424616a1f84e2a579f2eb2f1d9d16` |
| `database/migrations/migrate_add_screening_foreign_keys.php` | 3,018 | `1555d7bf39ae89fd104917e2bdb3581b524003ae7549a0feeed6bd2c17d7d9cc` |
| `database/migrations/migrate_admin_login.php` | 1,185 | `608e8da7df3f88f40e42a231ab3957ab78c142a0fcf3292254354f95c0aade84` |
| `database/migrations/migrate_admin_upgrades.php` | 2,304 | `110f72fe0fdd6e41ded2a40f85937fddacfc6a6af1832a89130fceda5252515e` |
| `database/migrations/migrate_assessments.php` | 9,428 | `25b65af2b24395a46e2556e8d095f04d6c97f6952ec3a4b9e071dad98837bd8e` |
| `database/migrations/migrate_ats.php` | 1,330 | `fe94b21ea714a977d8e50b1b98cb000df66b432ae016d81af3d4b4a0c51221e3` |
| `database/migrations/migrate_audit_optimizations.php` | 1,974 | `f6dc0a0bd5be3954e271a5c0f51cf6f781aa55f730c18725513663146f2fbd00` |
| `database/migrations/migrate_blogs_and_faqs.php` | 9,178 | `027ea675427fa136101d717f06faf10df4543d41322ed2c69fda9eb4c54685b8` |
| `database/migrations/migrate_bulk_imports.php` | 5,162 | `b4b08d96b57667c97c3204e8732eba68e249e970340988083ce48f92a58ab8d1` |
| `database/migrations/migrate_chatbot_feedback.php` | 1,156 | `246f2420b3bf863abbea98dc987a796ec4b685eb8e0a288537ace5d9b82d101a` |
| `database/migrations/migrate_cms_categories.php` | 3,622 | `f93fae8f8cee7d2f9ce3f343c5bf23b5ab121b1528ac347471669e4f6f38bf04` |
| `database/migrations/migrate_dynamic_configs.php` | 4,329 | `a7e673babb81dc4bca63a133f6974f3cd149f209651004963a6d473356c4dbcf` |
| `database/migrations/migrate_dynamic_menus.php` | 7,971 | `6dbee76e6985aba63da34a7428d45639fdb8438062c5fafa9cf916c033fa3e81` |
| `database/migrations/migrate_email_automation.php` | 5,677 | `0078a128e212a353f7b4a22b6718bf8097efaa757f0422d1cf2573edabff0ca8` |
| `database/migrations/migrate_fix_recruiter_columns.php` | 1,611 | `acbaa23f52f9770fb9de6e17f5c9feb34b91efc33f80d28092b0c70e50d301f3` |
| `database/migrations/migrate_interview_data.php` | 12,412 | `e00e649ecd325b89c1704dcb272923dce84767b933d7f100f8d019ccb632e0dc` |
| `database/migrations/migrate_interview_question_upvotes.php` | 1,076 | `588cda7e056d921e3bdc9c0e5a757a9bcbd0971c834cfb7c74a8dc9bee707ec0` |
| `database/migrations/migrate_moderation_logs.php` | 1,145 | `c21ec15108ec2658d985c8bbaffb6d2b8a629bcc566d22b11f6a737d205e37e9` |
| `database/migrations/migrate_optimized_images.php` | 997 | `4391a47cddb791835c7165d19b5e790a9ad9a7d2c841ed3991158af77bf1496e` |
| `database/migrations/migrate_performance_security.php` | 2,482 | `808e89ca9f7b3143367ed495ac6873dde0cef29b34b1821fbddcfdbdddc6235d` |
| `database/migrations/migrate_phase1.php` | 5,181 | `75282c464ba3972418cd89ad2e83aa5a3bb243ce2ac64864df7f02c0a8659dab` |
| `database/migrations/migrate_phase2.php` | 2,034 | `d9d35efaba742d90a78dbdb3740f38b6caac9d6dd3c2562de964bbcd70998d44` |
| `database/migrations/migrate_phase4.php` | 14,123 | `0028ae6eb061aa2773b13d6398ff15a44ab49d2ad2fef6046444232f260dbf29` |
| `database/migrations/migrate_scrapers.php` | 1,873 | `c75b5fdc26d68ed7d42a9148817dbe2142fbd57bfe42f354a38bef538d536acf` |
| `database/migrations/migrate_seo_security.php` | 3,002 | `66a7d6dbfaf2be5b0f87531a9c40724c3029672aca81e32acf09911c5802ce08` |
| `database/migrations/migrate_setup_locations.php` | 4,905 | `4ac12db4d57732b6e9dcf622b08e068bbc310ea2e793addbdcce994c29445f76` |
| `database/migrations/migrate_skills.php` | 453 | `8d49fb4dc90488e35d8a5db0ed5615757ff2a61e06685b7be9522d3836c8e03f` |
| `database/migrations/migrate_subscription_management.php` | 3,830 | `fd3f43a65b46dcede97411b68d7639c33184710ee3d5a13f9097cf05542e5926` |
| `database/migrations/migrate_video_interviews.php` | 1,268 | `b3ca255ddef2470c5efe8a9dab4d97debb0fa9525b9518b863c458012f1009b6` |
| `database/migrations/migrate_video_interviews_table.php` | 2,046 | `4b014ce2c65c745a936159cf30085d12d80ab5c337cd83177213b795bb5d14d4` |
| `database/schema.sql` | 104,171 | `666f58ddb974c090858c54c032255176b4b887a2c3c359901f68ad6b81892a7d` |
| `database/seeds/seed_india_locations.php` | 27,752 | `66a8b7d2924a58b868d05bfca0881c010e8216f8f7314caf3ac98c79cb02d7bc` |
| `database/seeds/seed_villages.php` | 1,651 | `be2753ba87bbe17906f2dc75fc5562ba44d9729ee961cbdf0b2fcbd3ceea61bf` |

### Public Web Root & Assets (198 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `public/.htaccess` | 2,007 | `a28bc90bf12c2f481498766b588ac0f1e37a73215d4c2d6a00d06539ee003e9f` |
| `public/css/auth.css` | 30,458 | `ac39fb4e258833c4f25dcd82a592cd4454a7771cbcbd9df7e6227432b8a88806` |
| `public/css/auth.min.css` | 21,907 | `d4b9ce588fdaf6a8a01c9c58dffecfae24f93ad3b48204e8864c517bc30f2b45` |
| `public/css/dashboard.css` | 21,501 | `078993515e332fef3011855fe3648280fc000a76b09484be21b6a3db23bb4973` |
| `public/css/dashboard.min.css` | 15,897 | `52fa1375ebcb352cfaed584237074d15b1d97c1c46ae04cce7525a7e951fdf55` |
| `public/css/responsive.css` | 23,129 | `bd1aeb26523ea1af215bd844f6c3c748e911203ce60795bf8ededd4c94482449` |
| `public/css/responsive.min.css` | 12,897 | `d726affef22d13de8e60fd4c810aaf577168cbd755322b45b76aeda26a7b370f` |
| `public/css/style.css` | 83,314 | `5acb3830b87874237f8f10a93c349b1d46e201afdba8614de66de742b651676b` |
| `public/css/style.min.css` | 58,457 | `5cce4cbc84c7a56b32503f6ae4f4fbedc8462e6e89d95b7ca24de94553399fc2` |
| `public/images/favicon.svg` | 479 | `af28870ee3f957e1d2cea74a201b12af8581622a60037bc734b8b62adff632cd` |
| `public/images/hero_hiring_banner.png` | 150,432 | `9d9f9fb26559947d46644c2ed06f7cf64e124b40a5623c22787cfc7097c38feb` |
| `public/images/hero_hiring_banner.webp` | 96,310 | `a9082aa25b65c108e6dc69cf2759f9f382e355ec56d7b9534f9d68d956ef7e59` |
| `public/images/hero_premium.png` | 208,249 | `f298dd7c67b46ff42a179ddaba88013b0de9a1525efd873f0ea32adda522a0a8` |
| `public/images/hero_premium.webp` | 138,734 | `2801d5c995a53debc0ccad4771f403e09e0f07f4c60b4492be75a2166a4e4d9a` |
| `public/images/og-share.png` | 51,073 | `6604adf6c133c52fcb78885a4ac30a8755dd82f7f73fdeb8d16225a832ed1657` |
| `public/images/og-share.webp` | 18,894 | `f4e801a0c48aa4dfec3e5876a74bb8681462ab591abc8ac1224dbc0f994e0ae1` |
| `public/index.php` | 5,133 | `61aa2dcfb2f1917d514729159395c8aeadfbf5c2ebaf0c5689b38dce91faa826` |
| `public/js/app.js` | 16,407 | `db92a678128ec716e5ef15e1318e7732773c2d8d579ef52b98471e1588857712` |
| `public/js/app.min.js` | 8,952 | `e8475454c9579692c9cd6461191016b2d8e0a334da44b7c885e61ece3729ec70` |
| `public/js/auth.js` | 7,700 | `44e6ba97a9818d9a35e48483e93378cea10faccea70036bdcea0e0268165664c` |
| `public/js/auth.min.js` | 3,663 | `c469360a5a573a179f1a5ae843d482db387356c0c980bc1e70fda204dc41383a` |
| `public/js/dashboard.js` | 2,808 | `20d339b5865e6c481e613f4699d52e3206f5a928b2fbeca4470644fa7d5b1175` |
| `public/js/dashboard.min.js` | 1,128 | `2ed06bf180f81fe0761c91a56e1ac9ca241bd91761cff4043edde292deaac95f` |
| `public/js/location-selector.js` | 42,129 | `1858d32149a1c72bd9e8b43fdbfe507e1525c237aa0d8befc7ff37b71a5f9a91` |
| `public/js/location-selector.min.js` | 12,658 | `9a3e55e4d7d9835cf3480d832f5b344562cc943302d67f732311efcf424d7057` |
| `public/js/location.js` | 365 | `43685644d0f7ce1e5f4b2bbea0334738079672ab1ef5a6b9cd212fe19321d043` |
| `public/js/location_hierarchy.js` | 375 | `7f23636207578dede09db22b8c6808976fa1a860c8d5434d687e2b7f21fea1a0` |
| `public/js/modules/admin-dashboard.js` | 12,955 | `43ce5f59723a6665c25bbabd0a7875c972745c94a28cc6a6f3a8eee5f396fd72` |
| `public/js/modules/admin-dashboard.min.js` | 7,176 | `3847007e07e8c86a206b6cbb92c344260196502482c3b0580290603c1891702e` |
| `public/js/modules/dashboard-tabs.js` | 17,049 | `dc9b90468fc0d4eb592b1cd21ea1be65ec420f3d669410fa5ebb94859d6d28b3` |
| `public/js/modules/post-job.js` | 13,424 | `e39e927921e4b72c6fb5e81c6708a181516c2616645e7f7e635e17a4ba1e9f21` |
| `public/js/modules/post-job.min.js` | 8,065 | `41bc02649323800fed4fa0294a853c38c27ac051d990d8ed54dccb52978b585f` |
| `public/js/resume-builder.js` | 146,584 | `71e929a8666f3d395b31afec136a92c940742bad2069b837b214a21446facaf7` |
| `public/js/resume-builder.min.js` | 121,759 | `6c5eda5577cc924ea90850b0573468f0aa9bd1409189abcf4f3333ecffacc444` |
| `public/location/country.json` | 56 | `add105c0ff6d06aed414c058057b6956f481cbcd2933c881bceb64c5a6aa99a0` |
| `public/location/districts/1.json` | 942 | `2bd464d8bf1b0ec1bb15e4a2c2da7b1e9685adefc15f81e37fb8f90e54687680` |
| `public/location/districts/10.json` | 1,052 | `8966aca6ea08d4bf66b52216923e1d19663bec424379cb0abb3f16d071de8f11` |
| `public/location/districts/11.json` | 1,351 | `8631ac7ba60dab134e983659d2e47c12af8eef99dc97bb659ec006eb6cb5e3a7` |
| `public/location/districts/12.json` | 632 | `8e1678508755efc0bdb1518b89896aa6ade0deccb3739a856b2760d0472f5eef` |
| `public/location/districts/13.json` | 2,228 | `a4dd4975e775ed634c1e4c6f79524a9b8a1dafffd8b9676062604db0cb2922db` |
| `public/location/districts/14.json` | 1,603 | `efd2e735b2113cfb3b601e534802f3271b6f8795da3fa2f75af6dcb9a1e8c090` |
| `public/location/districts/15.json` | 713 | `b7415673fdef67925d0d82d6b454c11ffbdca7fc2148843261ef4873638277df` |
| `public/location/districts/16.json` | 637 | `2589ecf130714edb9582b14272881a842bcedb717422a46fdf3dbcde5d7a977b` |
| `public/location/districts/17.json` | 476 | `0b92438990284f3c791372f797d1f891f44989e5e2d027089ade8e6e079e07a5` |
| `public/location/districts/18.json` | 690 | `f558298e52313028acb5f86a58de9c13880b47b4d3172fefb44229d16e598927` |
| `public/location/districts/19.json` | 1,323 | `44710f95629bc178fc5eac8bf2708e129adfa1dcebfea4c335d531ecd6c32784` |
| `public/location/districts/2.json` | 1,092 | `e4729929fb97848f146102ed2d5393cd90caf2ad69d7b3d18a65f5d5de9bd003` |
| `public/location/districts/20.json` | 1,004 | `aca58b4b97335ffe7b427759b05b0406e5fe0b9971f008236b1e9b23c579767c` |
| `public/location/districts/21.json` | 1,430 | `c16e99dfcd38ded2672a28dd4c85563833bd879c27b875fd467157c0311cf827` |
| `public/location/districts/22.json` | 276 | `e4f0c5953106991a8b3817cb39e8d67480e85eecdcf2ec9fbeeb0260377e73f2` |
| `public/location/districts/23.json` | 1,731 | `018bbfce1bfee4f94d0842ffade6e82970a9c14bb0618d76f46d93df93d989fa` |
| `public/location/districts/24.json` | 1,544 | `9bd0ebc8d3af9788e2a04ed8d3fb125f9f0fae00f41ff5fb9bc36e0e13393002` |
| `public/location/districts/25.json` | 362 | `c18b68213d177e78d26e238a51cdfbe8c9d93941eb3abdc2d73ddb2b321b915f` |
| `public/location/districts/26.json` | 3,307 | `5eb1aa20f2da0f0a47b372652e37388de9838149f2642513eb8fc8a08f60a6d3` |
| `public/location/districts/27.json` | 599 | `81cc65179292b39538337700d7cc60d682217a9de1572498363170c31a055b4f` |
| `public/location/districts/28.json` | 1,077 | `8deef3205dbb5ec40ffff76fd932a825f411c74f2d8b13b4aba2b5ff6f2f1e87` |
| `public/location/districts/29.json` | 153 | `aac9967b0cb1ecbb5307c5bcbf09d58a8c5b4db7c3efa2ddd963dbf56eec49a1` |
| `public/location/districts/3.json` | 1,500 | `e6a33fb7e6124c518589633257c23c7d83ffbdbeae1bbed7324b1b5166c3128a` |
| `public/location/districts/30.json` | 47 | `49a4cfc4cea07485898f4a64870293d9cd37492f368fee2ccbe9e6f5ebcdc8b6` |
| `public/location/districts/31.json` | 139 | `ef84b659647405fa884ea2f83dfda60d1fb44b833a3263855602b5f070a8f462` |
| `public/location/districts/32.json` | 533 | `b9a8e43334a309e15fa7a78efc4836a2f3731e2ba4eef3a686e0694bb6a8f7aa` |
| `public/location/districts/33.json` | 857 | `ccaab515350bb6e195642899ca253ead91128e4ab89d34877f295d7496a4032e` |
| `public/location/districts/34.json` | 82 | `ec17bbd10d0ca9962867a619ae471a4cac44e5460a63a83f505af6064e3d4b83` |
| `public/location/districts/35.json` | 48 | `506045cbaba1dd01e6174c500dc873d5ccb252d2471dcd2c8267bc11cf84eb2c` |
| `public/location/districts/36.json` | 172 | `bbc4352cccde4bcfa98bdac63795659a1f449cb19533098161af885d74a21490` |
| `public/location/districts/4.json` | 1,607 | `12518d434b3d98f280c379c9b07db533ea4df322034202cd6e00a2003b07c784` |
| `public/location/districts/5.json` | 1,403 | `43994a60d8869fa237145517b7d0d6875209115fabc8f4db294ecbeca337f967` |
| `public/location/districts/6.json` | 89 | `a45f3722d07e4deb3cf4afa44bb47cfab5cef5db8a9c5c9dd3beec4127bd0596` |
| `public/location/districts/7.json` | 1,415 | `ec5f8fde4b32edec9e0be9fa32c28cdd36621262886c2422e3172c65db09ed6e` |
| `public/location/districts/8.json` | 935 | `72accd0ec7d78bb3098ddc2fd482cf443fda09d118c208d4ef39a719b7b38278` |
| `public/location/districts/9.json` | 503 | `06ee538ea1637c7e491b797eb7533c77cd4c046fd518e0c36730217e610963d4` |
| `public/location/pincode/110005.json` | 192 | `916e9d8620b968deabbe9ed2c0060df20dbd0eaf6f3bd80183a271178051efd2` |
| `public/location/pincode/411001.json` | 187 | `f1515ab58af08312b45a3379aa1720c2fa1d80c7cc29d2afbf807d5e85e6dbc5` |
| `public/location/pincode/413705.json` | 185 | `46af7b06aca1540d5c759a613bc14f5c3dfdc20b6228389651c3fe3667d35c07` |
| `public/location/pincode/414201.json` | 182 | `7e405dcdd20a281884899d7f30b773d4fb34828d685c26e9d7dcf8ac998f1d6e` |
| `public/location/states.json` | 1,596 | `d865ba78f387e5b4ed20c77d30a6931533c27b3b87bfc4c744ffa1e28b043f9f` |
| `public/location/talukas/105.json` | 570 | `14425199ac3603aa8018f9542fe4734e1a0eb14869b4c33305253c862d91f0a0` |
| `public/location/talukas/108.json` | 725 | `8af6fa0ade056217f9602d056d9cf1080e2d5383150a36509c332e05a8c3be3c` |
| `public/location/talukas/127.json` | 178 | `90b2d805bcb13b40f3448b1b630ec3bef33804bb5fb3f4502d54bda1ab9d46a0` |
| `public/location/talukas/130.json` | 127 | `f3794bac6067818a915bbd0f85665350dde1783e43ea3e758effc792c08969fc` |
| `public/location/talukas/138.json` | 173 | `e2b42565cb9a88e011bb04796b2ddaff4da5c6001748a779068250edfb0e4514` |
| `public/location/talukas/146.json` | 225 | `34f9b9d2f86abad14bdd20c29e8044d46169a8e3f44ab73ef07245d801730880` |
| `public/location/talukas/155.json` | 365 | `e13ed41640593fa9253018557157e171e1176c3a5147816f76c019ff119c34b7` |
| `public/location/talukas/167.json` | 177 | `2f9e88ce09f065ceeaa939e63b99ab0b6f76a26fe43b2b94ade12055460ce04b` |
| `public/location/talukas/181.json` | 445 | `b8a76931721d73b4460906fa50e617feb50091e7f5ec2ace8dd632e24f306bb7` |
| `public/location/talukas/183.json` | 441 | `dc721fcc4bb7815bfc1e91b8f9c80c77618bc2513fa4df937103064fbf7497f4` |
| `public/location/talukas/186.json` | 308 | `1c64dab354c5bd6c603e553139ac76439a7fee7e64a8983e0144b545d6eade7d` |
| `public/location/talukas/222.json` | 353 | `42e60cc3cd1149b15aab3d398b16e4a25bd3760c2acde0be6f43709729aadf62` |
| `public/location/talukas/225.json` | 267 | `6d781eec670f23264793389c0af5a711064b3432965aa093031f190d45f2ffe3` |
| `public/location/talukas/227.json` | 320 | `21259d1a748cc834f68f0eefbfd86f8ffda1bc4323f37552e91daa763a4520a9` |
| `public/location/talukas/241.json` | 556 | `b32f1ff67e119ccc83205a85f9e21aff56843149fa84e054b41d117a3007e6be` |
| `public/location/talukas/248.json` | 444 | `b74633acaa502df3562684dd5ecb0f48af63aaf75e3993b67a89a95eb34c52ae` |
| `public/location/talukas/250.json` | 245 | `8257a52becc7c0f5823c7c53aeede3f4c602f067efea077f462f8d6a15dcf2a3` |
| `public/location/talukas/258.json` | 223 | `64e8e5fee9f7841c0f10dffa22520369311553ce450d47a7e8f7a3e035886c29` |
| `public/location/talukas/267.json` | 323 | `c6c5ca8ebe34e45eba5ae8e2a291261d4c900f13a9d64563e836662460620633` |
| `public/location/talukas/274.json` | 231 | `0bb06404600218f23205b0e70e8391cd0a316e021d9dc6505c7ae24ccd7bbb9d` |
| `public/location/talukas/298.json` | 173 | `cad5bf4bd104f71c5619614795976de914e0936bc4163c9de3f785dfcf410fe6` |
| `public/location/talukas/3.json` | 49 | `9e7a22686537208c92bc6bfdc70b802a2a3e55c86c56427bfd1baaa1bd46a30b` |
| `public/location/talukas/308.json` | 220 | `8029ca75c280ae6542f96df0f0d8b77bb4e10256d96fc015e9b38a688e84e599` |
| `public/location/talukas/311.json` | 173 | `e1a3309dd2de4961f48afaac59c10b269772f76750aada5f2ac2e6175165dcee` |
| `public/location/talukas/312.json` | 263 | `48f8d7ad3c45c879ffa5f2dd1de0582e55668aad47bed2a01e382a4bc3e28d38` |
| `public/location/talukas/327.json` | 391 | `e73571c808c723ca02052775fe1755e7b54b4dd08a8773619e942dec4fe8ecc4` |
| `public/location/talukas/328.json` | 341 | `efc6d65616f661f657f64033ed6158cd49b039a3e417a6ad74278ffae58ea1f3` |
| `public/location/talukas/339.json` | 308 | `e8c725cda0d5bedf29436f76d04bbbdc59e389e86a7b731a8931fdd0636ff061` |
| `public/location/talukas/342.json` | 598 | `3a02f4b79e8aabae33a83ce8562ba67ea192a7a07e44ad95bfe5422079cd0a41` |
| `public/location/talukas/343.json` | 302 | `6abf2a63628996da2a2936de3731fabb74113c6c32e71f8d37ccb97056aa921f` |
| `public/location/talukas/344.json` | 607 | `a2a703c56c689e339c26b73ac34b9e40a539fa0e6a1bd063c3057d21d2a1425c` |
| `public/location/talukas/345.json` | 394 | `d3fd4e665ad3e44f1a81309f7c92952cd113cb8b0fad3167267fb03e3b7f5110` |
| `public/location/talukas/346.json` | 471 | `e0937a5b638335f796b49daa1e2a36f55f3342fb9b474617703542b58afc1bbc` |
| `public/location/talukas/347.json` | 300 | `053a66ad503974f7dcb40dc612a007656b43df77083c36f6fe97c65a8187ff32` |
| `public/location/talukas/348.json` | 579 | `5bc9c0618ec8ab7762408356258e923abf4574f46b1f9831406fbd8775addc94` |
| `public/location/talukas/349.json` | 654 | `97de2338857b722652836848451046ae55c0371daa60bb7b75ecb5756bad7517` |
| `public/location/talukas/350.json` | 172 | `49e37d07ce2e029bf8f0fef35cee2ab87e08dc9d0013d326b751f02c2d929985` |
| `public/location/talukas/351.json` | 532 | `76d515f5209ab95721cd278e6aa43738d7e4aa42d691568bc09c2b98eaa8d5e7` |
| `public/location/talukas/352.json` | 362 | `d6bd0ca1a1ea22471467ed8cc9a5feca3921fbdf340b031714cf11e2fbfb3ccb` |
| `public/location/talukas/353.json` | 230 | `c66852ffbd13dc5525539f54390ab5d88505f3a54ae7301fae249795049171fc` |
| `public/location/talukas/354.json` | 665 | `fe38d09487adf792a2e5b1977b1f44ff7b011ed4648505290529f5189b7723f7` |
| `public/location/talukas/355.json` | 357 | `3a14f95e659256e18188a3f11a97bf3139de529b0025f5102e700de03c993089` |
| `public/location/talukas/356.json` | 538 | `2f79ee0e3660fa6b8c8c1e370dff305c865662d90edab20c9a60835d17e7dafb` |
| `public/location/talukas/357.json` | 439 | `e3827a1a0f599ad82abd2c6f8319e3892ba9789bfd3cfab6686eccee7b1e120a` |
| `public/location/talukas/358.json` | 47 | `e8c4790051ffde80745075e3cbca769f5d295d15ae5e71044cc077ffdc69164e` |
| `public/location/talukas/359.json` | 132 | `1058bb34c6dde96bf5cf4752ae8871092b9474b642483b0c9ec8bb06da354c34` |
| `public/location/talukas/360.json` | 620 | `5e42a9c3883463801295eee741505670bfaacde9ab8ab6bf3de8d240c2892aca` |
| `public/location/talukas/361.json` | 700 | `b75b933701858bb93b7f38404bf8ef675fc5f10e318d7b80060e1ed70e0cc889` |
| `public/location/talukas/362.json` | 267 | `8b4db16651b9b74261c6ce32c862fd4810d41594f40cb342cf4285f8d3c83bb7` |
| `public/location/talukas/363.json` | 660 | `e112bd037395e180baad0e08cfd77f5d3b5320ce322b61b1a5a0d2c0064a38ee` |
| `public/location/talukas/364.json` | 349 | `1b424d7d60fe50c8ff291b1fed3401b2f8f32585f2b5ea2132a9b3d693439dc3` |
| `public/location/talukas/365.json` | 349 | `1cbeb866345dcde479f95727a12efcf189f87fff8af8783d9476ae935fa7e5b8` |
| `public/location/talukas/366.json` | 392 | `4189e76809c291da3d4496a9507415382562e2f36bbc929f1038cc65e5f43d39` |
| `public/location/talukas/367.json` | 560 | `b4c0b3d0ae6181b8a1ec316699fab5da608b02088c789c0a62706c1f52ac655a` |
| `public/location/talukas/368.json` | 647 | `4df3637a99e5e62767e99fcc20f04b75b0ab4d57e7afff4b80065b1669d37d12` |
| `public/location/talukas/369.json` | 400 | `b0ee5ab1be0152d1cee15e8ed6248b44ac322ef2f21a3ede4ebc310ca4a868e3` |
| `public/location/talukas/370.json` | 482 | `eb78cc9d16af849f5d900836ec95a1acc43af4fe138d123fa9b323919d69350b` |
| `public/location/talukas/371.json` | 477 | `823f10d9a11a2487fc2366859b07cb581c5c0468648ec3b2fdfb76d9fa19b8c1` |
| `public/location/talukas/372.json` | 359 | `cddac3b8b357694fa65444759a19e064c8ea4920d2e07f7762abf7e7cc0c97d4` |
| `public/location/talukas/373.json` | 502 | `9d1215767a1a9dbd4e32d500e248f0625a92918356b7745501eb93bd16c0f99b` |
| `public/location/talukas/374.json` | 312 | `da43573bb8e67bf8b197484a45782896cf9d3a3e36f3f5d609007e084d021029` |
| `public/location/talukas/375.json` | 349 | `52bb556440f3afdd61d21586fa533d921456c6faf3f4f6241a74560a3a1fdce8` |
| `public/location/talukas/376.json` | 306 | `bb42e16be2ba4b6b288c2ac3e115794363a983e36d82c109bb40a0c0a15af550` |
| `public/location/talukas/377.json` | 702 | `e3f96f8607463a6c465cfc987783fd9076640c0d74902c49fc36dd95a41f3c96` |
| `public/location/talukas/439.json` | 631 | `292541c02c3b85bf5cd92ee17590f6def030e86b0cd29dd4249ae1a2bdbd5f68` |
| `public/location/talukas/443.json` | 836 | `99a7e0934c5fd74442f2552d8aebcc3da83d48c49f36daaf8b40b532a8a4adea` |
| `public/location/talukas/451.json` | 408 | `2715b772d6109d16aced5713b252e41bf005a4019be7ea95f96e6c7f1fccaff9` |
| `public/location/talukas/458.json` | 490 | `8ef222cf8b9fed52a30cb594152b35fceeda184df859a840cd9c14e814235431` |
| `public/location/talukas/463.json` | 385 | `2b9263e3135081da28c3d83525a4280656d070db78e79b87d2472d394c3bd161` |
| `public/location/talukas/465.json` | 229 | `0c2afc3233db6e3fc10e335ac86152498f1f1acf4f448c44e0457e76a9a5d250` |
| `public/location/talukas/472.json` | 342 | `8e54f90da52cb474b531d86d313bf58285f1071de31faf61b4a111b96792a368` |
| `public/location/talukas/474.json` | 317 | `8af2f4e40ba86226040f2c4b8e8386c8a8dd9425da0ef8572e3b0fefe6726bc3` |
| `public/location/talukas/480.json` | 217 | `11776cfb015d46935e331c38a079eb0cab649a8f55874b563134b263e63f0a3d` |
| `public/location/talukas/492.json` | 364 | `2908c45854f897e158ce3f12dce4ea9242f56b2fee58f49a008830a867d866b4` |
| `public/location/talukas/500.json` | 493 | `f4a4886899055a8f932d64e77a550440a2ea23d43edaa1374b085e8e5703a8d5` |
| `public/location/talukas/505.json` | 407 | `310f9f915a1e21a92b8b659ca84ff0aa370bab1e97592116d38010ee257be287` |
| `public/location/talukas/507.json` | 353 | `10fe9ba3eeda2bf163251ead70a2bc7ecd93463d73d43197f50b15aded29c743` |
| `public/location/talukas/517.json` | 396 | `bf341599dd46ba09b6709faa8e6e3c5e9d8e17d92c0b7908f382c1b77c4124b1` |
| `public/location/talukas/526.json` | 373 | `67b86ba0d8a9e7a3f6efc443951dd1a71a0a8a5c12c416c5c8e7958b5377a764` |
| `public/location/talukas/527.json` | 330 | `448540fc025a475a94b756fde7efdd5d8d8a0f34214a505dfa78ee3873fc2828` |
| `public/location/talukas/537.json` | 476 | `005c53c39e3a9dc2f985a738cd3d8e2d28b503337d5278ae85e69a2a9b81826b` |
| `public/location/talukas/546.json` | 397 | `603ab258da0a4dc12704dd8992c82b3cc628885e76778041337ec9f11ae5ac8c` |
| `public/location/talukas/549.json` | 386 | `d78f2d2bb0d0bbc1d6742dfe64362017a13b5712550badb8263ca3dec7aa4e9f` |
| `public/location/talukas/603.json` | 314 | `a99cef5ee86ae09ca510112a71a41241665dd6e78b07baa91313302741e43ba7` |
| `public/location/talukas/632.json` | 181 | `8430bc1755c91aabc2fa71990163a79cff9d629f4b90884505213543cc91e76b` |
| `public/location/talukas/645.json` | 224 | `d5dd4ee4cdd4ba385c5c1ba73eb96e292d46dd70c8dd7699c92937de1eb6bba0` |
| `public/location/talukas/651.json` | 242 | `ce8355e0abd26ccd757487bb106260915d2f6aef92489cb4b31d24bf23123a48` |
| `public/location/talukas/655.json` | 266 | `51e39ff27dad7d80a773c6163c9a3de647d4a83d2472572ab0bf37173923ec8f` |
| `public/location/talukas/657.json` | 220 | `949cca71c8381901300a4165dfa1cfe54a218d151e087eaf109329764b723e48` |
| `public/location/talukas/663.json` | 347 | `bc4614b4e7bb17452363eaecbd7551faad61bbf4cda94f39bdd9574d99111cff` |
| `public/location/talukas/677.json` | 180 | `1dbb0f6c7b78ae91859623d691fa640668e92debc345b851320fd5191777a155` |
| `public/location/talukas/697.json` | 407 | `2c3a76ed8cf5bc6d27c7bba23c0367d2f77171d3b34a12bf8a3a893a821c9b50` |
| `public/location/talukas/698.json` | 364 | `26e0e3e859de35e80180c916b92d92402e6851580a2a9bcb2031aeb175b0d841` |
| `public/location/talukas/702.json` | 45 | `2e209a0d87e139c0928a65a049bf0148df500279644b78773a8fdea23bf0d4ad` |
| `public/location/talukas/706.json` | 496 | `5a2b76ab9360fd7a4584b656f7bd2256b1554012a877ec0917a18a5564267bae` |
| `public/location/talukas/708.json` | 439 | `7dd4dc37ee3a9b914705fe6302ba70659bd4c8a1ddb597f0a2e324b9a05c5a88` |
| `public/location/talukas/712.json` | 504 | `8a164a9e7f4f877f9689ba96180e928f2f84c776108f379b9fe58afc17d49631` |
| `public/location/talukas/88.json` | 488 | `3ac4e9353805c1933c50859eb032357b5f67fae8b86846077d10bf6233d3834d` |
| `public/location/talukas/93.json` | 731 | `8a65cd5d4ca67763d1e2a9f63670df12bac2117e90f4fcc9ccaa35b78a219679` |
| `public/location/villages/11.json` | 967 | `3f485ec8368388a9f3b0007aa27e363ec7e58c2112bce318440c5b3d14b45c97` |
| `public/location/villages/248.json` | 1,288 | `06d10a8e4aa689e77a687c83d8a5e960df477a2d66160aa82d0701716d5a57ec` |
| `public/location/villages/253.json` | 1,116 | `ace691fc6e153951eab5c5250612b99d6a459d2010cc50ffabf5b055b799b97a` |
| `public/location/villages/846.json` | 500 | `b0355dc09298f630eec4b3879fa8c0082f26c062939b956e523c812e6c3f7c5a` |
| `public/location/villages/9.json` | 1,431 | `b9529724b540206acf1766e469ac178ffd6270eca8822a41e8df317c37f48967` |
| `public/robots.txt` | 203 | `b59e0e4d3a8128a07334c5b4a4430be463850d11c765f581b43384db4ddee6dd` |
| `public/sitemap.xml` | 205,801 | `dbd69453b76dbd1fbc949a12e914f96f131ec56f9e3176cf3f209aa5fef719d4` |
| `public/uploads/.htaccess` | 111 | `8df65afe491bef8a19d945274d29e189fbdcb2e909b3b8b50f9d55be49a3a41c` |
| `public/uploads/ads/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `public/uploads/avatars/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `public/uploads/blogs/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `public/uploads/company_logos/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `public/uploads/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `public/uploads/resumes/.htaccess` | 294 | `17d363918b001cbf21b1130a03a5a320d6f5e4172c33eb5f541d95f79a2166f7` |
| `public/uploads/resumes/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `public/vendor/fontawesome/css/all.min.css` | 102,641 | `c22cfb6520a7fdbb738632834019acf47c78b1279462c0eb4cb83bae83ecb5a7` |
| `public/vendor/fontawesome/webfonts/fa-brands-400.ttf` | 207,972 | `5656d596bc597165a42182f67b2b9f17d2ae47a9e3ef1b042b9a729739730705` |
| `public/vendor/fontawesome/webfonts/fa-brands-400.woff2` | 117,372 | `3a8924cd5203a28628716aedb5cef0943da4c3b44e3ffcee90ab06387b41c490` |
| `public/vendor/fontawesome/webfonts/fa-regular-400.ttf` | 68,004 | `5d02dc9b858e3c85a794f87e379857f4fedc4e26cf15001714a9a0e0b1d2294d` |
| `public/vendor/fontawesome/webfonts/fa-regular-400.woff2` | 25,452 | `2bccecf0bc7e96cd5ce4003abeb3ae9ee4a3d19158c4e6edfd2df32d2f0d5721` |
| `public/vendor/fontawesome/webfonts/fa-solid-900.ttf` | 419,720 | `fbbf06d7437aa30f3cd44c968380193545a8fc3eadfb7ad897bbb101eefec5a2` |
| `public/vendor/fontawesome/webfonts/fa-solid-900.woff2` | 156,496 | `9fc85f3a4544ab0d570c7f8f9bbb88db8d92c359b2707580ea8b07c75673eae2` |
| `public/vendor/fontawesome/webfonts/fa-v4compatibility.woff2` | 4,792 | `4d4a2d7fd1c6684845cb174fdd7fc073bd64cb741286fb247f8b76c2b7b852c4` |

### Vendor Production Packages (82 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `vendor/autoload.php` | 748 | `a11c19a71513fe21ef92c1b5f8471ded2bcdc1362c9b90169e0035b5a27f2a95` |
| `vendor/composer/ClassLoader.php` | 16,378 | `d4b2313e562edf942838ec316d983c1a3459ca67da3e5658e861200b0b3693c2` |
| `vendor/composer/InstalledVersions.php` | 17,395 | `1e4525198301d1ed1f87ac3df2a8555a6f139f8df30a703d0b775a61963c96e4` |
| `vendor/composer/LICENSE` | 1,070 | `c8cce4b6b9729f264ffdf9296d505d63432497feeed1f586d1902b942197e024` |
| `vendor/composer/autoload_classmap.php` | 7,509 | `f21e7804532d00bf74d80f6d2c5c74544ea8b3c3d29911ce8c153cd1b1fedef5` |
| `vendor/composer/autoload_files.php` | 375 | `b9b7bac2c9be29e8a20fad01bc3fa4ae94fb783c35733eec3e41f9ed5dc7eeb1` |
| `vendor/composer/autoload_namespaces.php` | 139 | `ede505407590638a435137f4e060136f1008de79fc169b3de9793423b0cea38c` |
| `vendor/composer/autoload_psr4.php` | 254 | `767c7c3f6d04b05b62e1f77663fb325f11cc866f071e721474876a69cf088064` |
| `vendor/composer/autoload_real.php` | 1,672 | `740396df927671b79cc91cde2c3df4232280b5af0ff28bbfcedb8534162693b0` |
| `vendor/composer/autoload_static.php` | 10,173 | `66b8ff55e0107155604e25905ef3c81530a030d7c934f8f13e6c149ae4b1d55d` |
| `vendor/composer/installed.json` | 3,914 | `1145b6806c8bd7ef252ea41acc2de61b0e571b87c5ffb99403cc51ab934519b0` |
| `vendor/composer/installed.php` | 1,072 | `c1d9173a7317dd49749fbc0d942e681f10bcb287e25c5750e8ddc2e931a1cae3` |
| `vendor/composer/platform_check.php` | 917 | `d9d67386b623922c4821f6a1a25980950a0d7815c0eb909759e79c4bab12474e` |
| `vendor/phpmailer/phpmailer/COMMITMENT` | 2,092 | `340ae872d625b128586b8751f3d599f63893417d8867cdb488702c48ea58fbc1` |
| `vendor/phpmailer/phpmailer/LICENSE` | 26,529 | `a1a33180d02960ab1c5de36cf20b1a2f0fe9888d83826ad263da5db52f1b183b` |
| `vendor/phpmailer/phpmailer/VERSION` | 6 | `511a8bbd0ef0e332c8286ff60c232bfc1c804c0ba11eee76606cdfdc1722de92` |
| `vendor/phpmailer/phpmailer/composer.json` | 3,016 | `0d29d0a9c86be376433530333bee758ba563e7267347300c181299f5a1d920a4` |
| `vendor/phpmailer/phpmailer/get_oauth_token.php` | 6,304 | `c461d8181348df478a5639013af6719e89182bd6153b2e48469525763371f743` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-af.php` | 1,584 | `d4c5272712f1b1cd6b3d08f83a89fbdae257de308a58e6eee1f4e7f519c86062` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ar.php` | 2,024 | `ad11ffbf21f84fe6e812a0cf4f82df4412dd232ab6f6b6fe47e2c760845ec04f` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-as.php` | 3,792 | `8aaaa3925b2e79a475ffd7b65e29406b1e86c8ea48a666ec32243668f5e28494` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-az.php` | 1,749 | `8b116561af83e2bd1ef3319ff8103f169883e89efab592115d98c9ae7c09d6df` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ba.php` | 1,745 | `df573ba9a9431bff2c602b7b297040e0f9cf9b319562f17c686f01f1ed4ebfad` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-be.php` | 2,178 | `47c51cef7371142b993b58764c0abd4e82fe7213f9bd85b6dcfb24d0acd223ec` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-bg.php` | 2,196 | `9a556b5ad45ead80d7331f5ed713799e7fb810c52f8d7913725585fbeff084c2` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-bn.php` | 3,845 | `ff7842ce6fdc7cbb846b16f292e126fbc578e0c27da48092e4a5f44d928aebe6` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ca.php` | 1,730 | `2b62db0921d2d321c80869bc9544b744747fd7cf398cc17358c0ae0b2533548c` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-cs.php` | 1,798 | `4bdb6445032c31fa1c41d65b8840f4fed0c30b96a6e68418ea6968e6de49f664` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-da.php` | 2,752 | `bd266892cb528bdb3a691d1716f139c3c84435272e93ca7e6a0b70e74f3e1ce2` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-de.php` | 1,886 | `41e9bee22a8b00d42b28ebadae85ba531134a2482108489c0e5ced6ddc25b062` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-el.php` | 3,307 | `3760e138e5c0fdc17a896718d2d86239b6d2d936abc0cf016fc5350ee034a8dd` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-eo.php` | 2,766 | `bf02aaf8e09a94ec0e20355dfb6e0f1a37a56ae06944014c277de208e39b16f9` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-es.php` | 2,831 | `182270f8e64be0dcbb5c22c6c672efc5a3da4c0295b4d2d69373e18424657a91` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-et.php` | 1,744 | `7a854b796bc5058913ab5f5ad489b02ed246ad49220e844a1c3fbb0ffa908fa6` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-fa.php` | 2,079 | `7e38e2e75326d9d7bbb87fc4f6dc5c40ce79c9ce43016a707e84af9d7e332102` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-fi.php` | 1,659 | `3efb47c9e164860b45ee3a9f707975210d7f87bbc356a7dada075528fc37052c` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-fo.php` | 1,637 | `2b778d73170ff1864126bd65839d39098a9dde290e31fe6ea6719b68a030daa2` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-fr.php` | 2,732 | `1d816ccae7fa8eea24907686ffeeeeb5861ffdf794690e6a91c142d49d05efd7` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-gl.php` | 1,742 | `fe2fd5068446a04e73ca767ca05eba81f6648fcb93988a307a4dbd619054780a` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-he.php` | 1,812 | `7d944fe5e073d0dfb8a53cf9f8e9c409d40f5f0149ce6d47c1f4088cb28d69fe` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-hi.php` | 3,768 | `2a260e1b5f0d7efbfccc436ea040aa172ecd5ac8ea394482c0dd9a2e7c9d3206` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-hr.php` | 1,754 | `b337f280f2e5f087daaa44bd1f359bbc41e01062cbd07a5c67345a45a01ccbaf` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-hu.php` | 1,717 | `94045618ef5a86dc4f8176f3ebae3fbb1e29b7ef7cb1ce99ba57ee4724aef3be` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-hy.php` | 2,185 | `52fc3f40d24d55ef95702a59ec006c4c5996a22e54a6b00e54a25707db341629` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-id.php` | 1,997 | `a9c606b5da1470c02140c96c1ef3fc5ba1175ad0ce119b6f2d93e02c112d2ae1` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-it.php` | 1,819 | `06e7faf9dc2dabebe8ea8c684eb9b798ffd241ce039945a8e5583993705b1c3e` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ja.php` | 2,934 | `c1cb38a994fb2f1b523dc622174dd4f7b9e9ba20e8cd864ae44744bd2b8050fc` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ka.php` | 2,884 | `0bf765b1e28e33947df929657c325cd957c506ec42d44d2a32b3d30794f09b31` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ko.php` | 1,771 | `674f7f333694475a3a6164c1c5cb84e25f94a5b0d3118cb49ff2e5a318260c64` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ku.php` | 2,238 | `4cc2ad8c0516ce01090997c802c7cdc3362e974e55ea26823140e60d50328f71` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-lt.php` | 1,627 | `ee21a138a136caf9b213b3fe9f070afb9c20f4cdd51178045798bb60ccc82865` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-lv.php` | 1,643 | `a986f934cb4a2b9cf5bad1c150f0af9d8a0c7745d36b9904882d68b1bb07fb5d` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-mg.php` | 1,782 | `eebd4b1c9caa2b0ad5637b623cad66a0b67363a2e752cbd86eacb2139636fd85` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-mn.php` | 2,186 | `e1b246c27568a92fef27a44e9601ce3ff41ca0dac0f564782dc46bfd03f42724` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ms.php` | 1,734 | `f6b8ec01f2734624eadb3e9135e408a5a6da20a5a684b5577d7ba29bddd4b5aa` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-nb.php` | 2,698 | `ab8d4793108063c90914114c6686aacf79aba80a1e7c7194885851942dcdd520` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-nl.php` | 2,801 | `fdc521f74bcf25bde2395483441c7920919b26f7b181d89602fe0807868620d9` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-pl.php` | 2,676 | `9c00369f9bd935c4fa6faaf2692a8511369993119a0294c1badc33313f8d6e91` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-pt.php` | 2,465 | `588e547a80a7c867594f2e956ca12625d3b48446b16cd0e47f48fea71ef3ed2c` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-pt_br.php` | 2,719 | `8965d817b5667787efd6ffe58b15af236e51ff085594562fafccaf85d9f1bcd8` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ro.php` | 2,448 | `f0cf6c8032723215293095e7a9b2f2a9c1159bb51221511efb6163f4096b9232` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ru.php` | 3,297 | `981aa0630326df0b5dd48da086c19c4a329571a7426c36f6e08ff6470f24687d` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-si.php` | 3,425 | `502364f4ccb0c546093c13b4fc2a9ef15e0d47b4e4b789729d72b6cb33c6871e` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-sk.php` | 1,909 | `b3327b7d377f16e0aeabca54ca2c8906e23c5a77cdb19d2d4fb85f0bbd39d3cd` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-sl.php` | 2,577 | `642ab71b9a02ee00abc39516e6d005957beff6dde91948155d0f25ce4f98630d` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-sr.php` | 2,301 | `9982802bafa971f1d2e376fca86f8da86c7e43158ef6d3cb6f7c3ff51cc1c7e9` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-sr_latn.php` | 1,814 | `0f67cf31fa3b5f2db2a2c74911096a73892377096c966923c0dc1fbbbc612a32` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-sv.php` | 1,610 | `c1cb0390311cdff2f93ab37fff165b389fa74dca7f6341ce08240eca886b5ac3` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-tl.php` | 1,721 | `48fa60bb2a88fdeb53960878fd0cdf88f7a59736a9efa487787b61de1c5d9db9` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-tr.php` | 3,053 | `5a12fa276a53c54fbe3d3940d982142c64736aeea8eb12ce712552e2350b43d8` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-uk.php` | 2,282 | `767609225673b2983c2cf7b208ae954d49d7728287da2c2cb859ca8c9273efd3` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-ur.php` | 2,265 | `4404c38f4f64a1098678e0d30a62c63cd1dd56949fcc7f6ea89557fbf0693e06` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-vi.php` | 1,793 | `3b5acbfceceb34f90dc7f905f044a51e48cce7f79cbf998b579b8bf00fa1fabc` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-zh.php` | 1,669 | `ad235ae24994a85b63ff1bd2dadab9de1f2806a9764c162cf047459fa037814c` |
| `vendor/phpmailer/phpmailer/language/phpmailer.lang-zh_cn.php` | 2,333 | `cd53b733c64eeac233b140e33a6d58d337cd1ac28d6a5cd3231d87169f548c07` |
| `vendor/phpmailer/phpmailer/src/DSNConfigurator.php` | 6,883 | `429f5f0a962864ec7b67efd572c0f85cc0f33fd4585413d8dc80d41c8562399e` |
| `vendor/phpmailer/phpmailer/src/Exception.php` | 1,256 | `22ab858ae438d98f58f41f38ad2191d1b0d59570aebea0463a7948cfae1021b7` |
| `vendor/phpmailer/phpmailer/src/OAuth.php` | 3,791 | `44b2c9a3b6e538a65b90261251f197d700e2eb90d51d4944fb80577263210fb4` |
| `vendor/phpmailer/phpmailer/src/OAuthTokenProvider.php` | 1,538 | `f2318ea1b2841b2481b636e205c281a733f9de944a71ae403e0b59fa71219572` |
| `vendor/phpmailer/phpmailer/src/PHPMailer.php` | 196,355 | `45599a196ae7944ee2dcd4f3d3da0ac4243513d346b2d77bbd15dbd0c37f7064` |
| `vendor/phpmailer/phpmailer/src/POP3.php` | 12,849 | `f23c66c56efa2d5aee5ec828917b7fc071b600b94c3b59655aaad8d8554cd866` |
| `vendor/phpmailer/phpmailer/src/SMTP.php` | 53,629 | `522bcf0d07be7e7e00114711db5c9ce2b4d59ac041c5ec36eaadd979d5fa7046` |

### Cron Runners & Schedulers (6 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `cron_backup_db.php` | 3,513 | `4321762cf66da1bd5d348f896776dea3284de54d69d1f8c1f55db4ccae4f116b` |
| `cron_expire_jobs.php` | 2,925 | `ce9dfd1e26e9b118a8e42c1e7b69fbf3508a6a7048200295cf6948a97df44d52` |
| `cron_hostinger.php` | 1,105 | `bb3d84ef69b089cf54b6d5f313fb601045c3c38126e7c215eb095e45d186ef77` |
| `cron_match_alerts.php` | 204 | `0eb30bbb4eaf86c7428d8ffdcb7f2da7556e1787729302d76cbb803ca93cf87a` |
| `cron_run_scrapers.php` | 1,191 | `b722fcaad40f6b1ff6a335922f01ae19c312b175620ee53a6b2f575c4e9725a6` |
| `cron_send_emails.php` | 16,719 | `a8d02c6508eb9a7814a4e074a68be8b65be1667532ef963a1884e2802ff5142c` |

### Configuration & Guides (39 files)

| Relative File Path | Size (Bytes) | SHA-256 Checksum |
|---|:---:|---|
| `.env.example` | 2,404 | `11cb4a2ab5e25ff6d6f642bb2b53a946d93d68d3cc311a5a6a0ca3809380d00c` |
| `.htaccess` | 2,375 | `5419867edca333c0f677f749c36ad977f4aec197d8ecf9252562db3ee202d69a` |
| `HOSTINGER_GUIDE.md` | 4,974 | `65a00f248ce4ada7eeb77b71b65e6030cbe1d714063bb8222476a470d2c98cdb` |
| `app/Config/constants.php` | 6,339 | `a490c7c4f64304e1f2eb05f58a3d7475e57e50d32759931a6ef8943feed47d9d` |
| `app/Config/database.php` | 5,613 | `b28583701f83d381b07ec80f26a930d1244ce357d2dfb790cd4dc7a3074271e8` |
| `app/Config/lang/en/auth.php` | 2,847 | `5043b56dcf55b7c8314626e3b8db254098f6d210f69354af58e4eeeefac95e83` |
| `app/Config/lang/en/common.php` | 4,136 | `194f22de8f241d03202c3d9b821ef286ad8f778193d8083cbfa0253560eda1a0` |
| `app/Config/routes.php` | 526 | `a9b6e9afca71a2371c4579801dc1e3160dd8a537cd91044792f03fa64b740b4a` |
| `app/Config/routes/admin.php` | 21,162 | `0864ae4aaa2985f7e22426c979681270b22b6641e451cb0248517c5c82895704` |
| `app/Config/routes/api.php` | 4,839 | `f5b9d601ed6de44aa3dd28da6835641e19b5d3dca2c0f697f169ad66180c2463` |
| `app/Config/routes/auth.php` | 3,381 | `439b9ae8a0bc8490984be45afeb0323c2be1e0e22f5eed7c5c7e59d39e983c4b` |
| `app/Config/routes/public.php` | 8,061 | `9418824d8d6e6737a60e5aa4fe4b9015de1caeeca408cdbd372af69b43727809` |
| `app/Config/routes/recruiter.php` | 8,145 | `c8bc2347dc136cd615d7bbb7da4501ab540ca1488f81802be95f9390180e869e` |
| `app/Config/routes/seeker.php` | 10,755 | `a9141b406792d6598d7416edb0f9038099df1d75dea70cede12502cf44ad252f` |
| `app/Contracts/AIServiceInterface.php` | 1,044 | `c56864add228228a2df2477528798cba429d77a40da4784a6ff5a040245ab31a` |
| `app/Contracts/MailerInterface.php` | 830 | `e2ac46e4ad4018c64880f789269fcd37a8cfa289edb05bd1ba86070b93f6c454` |
| `app/Contracts/PaymentGatewayInterface.php` | 1,100 | `11b932c3c9a75bfd9f62a9d06a28d613bb30df2bb274cde6f1ea2572c811891e` |
| `composer.json` | 788 | `dd2124e258fa9ce3599efc7b6291cdd1c9fdd943cf26f7600945b743a3867142` |
| `composer.lock` | 4,302 | `7ab9777120f15e4e472940859591924040df00ae3bbec4e23343d0415b14db1e` |
| `writable/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/backups/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/backups/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/cache/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/cache/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/logs/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/logs/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/rate_limits/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/rate_limits/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/session/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/session/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/uploads/documents/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/uploads/documents/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/uploads/kyc/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/uploads/kyc/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/uploads/resumes/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/uploads/resumes/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |
| `writable/uploads/screenshots/.htaccess` | 45 | `d31e128342ef544d83e9bb2e16b9c963e6d1c0a497472ead8432a2f5037e68f0` |
| `writable/uploads/screenshots/index.html` | 122 | `f10142578047ea8eb084cc927d07fb6a61e84670481fb7db1d42fbca48456459` |

---

## 3. Cryptographic Verification Instructions

To verify the integrity of the uncompressed production release on your Hostinger server or local mirror, execute:

```bash
# Verify a specific file against the manifest:
sha256sum public/index.php
sha256sum app/Core/App.php
sha256sum database/schema.sql
```
