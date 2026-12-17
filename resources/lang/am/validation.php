<?php

declare(strict_types=1);

return [
    'exact' => [
        // WorkspaceHomeResolver
        'Go to user accounts' => 'ወደ ተጠቃሚ መለያዎች ሂድ',
        'Go to system overview' => 'ወደ ሥርዓት አጠቃላይ እይታ ሂድ',
        'Go to asset dashboard' => 'ወደ ንብረት አጠቃላይ እይታ ሂድ',
        'Return to sign in' => 'ወደ መግቢያ ተመለስ',

        // PasswordPolicy
        'Password must be valid UTF-8.' => 'የይለፍ ቃሉ ትክክለኛ UTF-8 ጽሑፍ መሆን አለበት።',
        'Password must contain at least 12 characters.' => 'የይለፍ ቃሉ ቢያንስ 12 ቁምፊዎች መያዝ አለበት።',
        'Password must not exceed 72 UTF-8 bytes on this deployment.' => 'የይለፍ ቃሉ በዚህ ሥርዓት ላይ ከ72 UTF-8 ባይት መብለጥ የለበትም።',

        // AccountManagementService
        'Role name must be 2–80 lowercase letters, numbers or underscores; reserved role names are not allowed.' => 'የሚና ስም ከ2–80 ትናንሽ የላቲን ፊደላት፣ ቁጥሮች ወይም የግርጌ ሰረዝ መሆን አለበት፤ የተያዙ ስሞች አይፈቀዱም።',
        'Role description must be 255 characters or fewer.' => 'የሚና መግለጫ ከ255 ቁምፊዎች መብለጥ የለበትም።',
        'A role with that key already exists.' => 'በዚህ መለያ ሚና ቀድሞውኑ አለ።',
        'Password confirmation does not match.' => 'የይለፍ ቃል ማረጋገጫው አልተመሳሰለም።',
        'Assign at least one configured role.' => 'ቢያንስ አንድ የተዋቀረ ሚና ይመድቡ።',
        'That username is already in use. Choose a different username.' => 'ይህ የተጠቃሚ ስም ቀድሞውኑ ተይዟል። እባክዎ ሌላ የተጠቃሚ ስም ይምረጡ።',
        'You cannot remove your own Super Administrator access.' => 'የራስዎን ዋና የሥርዓት አስተዳዳሪ መዳረሻ ማስወገድ አይችሉም።',
        'You cannot deactivate your own account.' => 'የራስዎን መለያ ማገድ አይችሉም።',
        'A selected role is not configured.' => 'የተመረጠው ሚና በሥርዓቱ ውስጥ አልተዋቀረም።',
        'Account not found.' => 'መለያው አልተገኘም።',
        'At least one active Super Administrator must remain.' => 'ቢያንስ አንድ ንቁ ዋና የሥርዓት አስተዳዳሪ መቆየት አለበት።',
        'Super Administrator accounts are technical-only and cannot be combined with department roles. Create a separate account for department access.' => 'የዋና ሥርዓት አስተዳዳሪ መለያዎች ለቴክኒክ አስተዳደር ብቻ የተወሰኑ ናቸው፤ ከክፍል ሚናዎች ጋር መቀላቀል አይችሉም። ለክፍል ሥራ የተለየ መለያ ይፍጠሩ።',
        'Invalid role value.' => 'ትክክለኛ ያልሆነ የሚና ዋጋ ነው።',
        'Username must be 3–64 letters, numbers, dots, dashes or underscores.' => 'የተጠቃሚ ስም ከ3–64 ፊደላት፣ ቁጥሮች፣ ነጥብ፣ ሰረዝ ወይም የግርጌ ሰረዝ መሆን አለበት።',
        'Display name is required and must be 160 characters or fewer.' => 'ሙሉ ስም ያስፈልጋል እንዲሁም ከ160 ቁምፊዎች መብለጥ የለበትም።',
        'Email address is invalid.' => 'የኢሜይል አድራሻው ትክክል አይደለም።',

        // EthiopianDate & EtbMoney
        'Ethiopian month must be between 1 and 13.' => 'የኢትዮጵያ ወር ከ1 እስከ 13 መሆን አለበት።',
        'Enter an Ethiopian calendar date as DD/MM/YYYY (for example 15/06/2019).' => 'የኢትዮጵያ ዘመን አቆጣጠር ቀንን በ ቀን/ወር/ዓመት ያስገቡ (ለምሳሌ፡ 15/06/2019)።',
        'Enter a valid ETB amount with up to two decimal places.' => 'እስከ ሁለት አሥርዮሽ ቦታ ያለው ትክክለኛ የብር መጠን ያስገቡ።',
        'Amount is out of range or has too many decimal places.' => 'የገንዘቡ መጠን ከተፈቀደው ገደብ ውጭ ነው ወይም ከመጠን በላይ አሥርዮሽ ቦታ አለው።',
        'Amount cannot be negative.' => 'የገንዘብ መጠን አሉታዊ ሊሆን አይችልም።',
        'Amount exceeds the supported maximum.' => 'የገንዘብ መጠኑ ከሚደገፈው ከፍተኛ ገደብ በልጧል።',

        // RegisterAssetsUseCase
        'Select an active asset category.' => 'ንቁ የንብረት ምድብ ይምረጡ።',
        'Selected default location is invalid or inactive.' => 'የተመረጠው ነባሪ መገኛ ቦታ ትክክል አይደለም ወይም ቦዝኗል።',
        'Acquisition date (Ethiopian calendar, DD/MM/YYYY) is required.' => 'የግዥ ቀን (በኢትዮጵያ ዘመን አቆጣጠር፣ ቀን/ወር/ዓመት) ያስፈልጋል።',
        'Enter useful life in months (e.g. 60 for 5 years), or choose "No depreciation".' => 'የአገልግሎት ዘመንን በወራት ያስገቡ (ለምሳሌ፡ ለ5 ዓመት 60)፣ ወይም "እርጅና የማይታሰብበት" ይምረጡ።',
        'Useful life must be between 1 and 1,200 months.' => 'የአገልግሎት ዘመን ከ1 እስከ 1,200 ወራት መሆን አለበት።',
        'Add at least one asset line.' => 'ቢያንስ አንድ የንብረት መስመር ይጨምሩ።',
        'Add at least one asset line with quantity 1 or more.' => 'ቢያንስ 1 ወይም ከዚያ በላይ ብዛት ያለው አንድ የንብረት መስመር ይጨምሩ።',

        // ManageAssetUseCase
        'Asset record was not found.' => 'የንብረት መዝገቡ አልተገኘም።',
        'Disposed assets are archived and cannot be edited.' => 'የተወገዱ ንብረቶች በማኅደር የተቀመጡ ስለሆኑ መስተካከል አይችሉም።',
        'Asset name is required (max 180 characters).' => 'የንብረት ስም ያስፈልጋል (ከፍተኛው 180 ቁምፊዎች)።',
        'Select a valid active asset category.' => 'ትክክለኛ ንቁ የንብረት ምድብ ይምረጡ።',
        'Selected location is invalid or inactive.' => 'የተመረጠው መገኛ ቦታ ትክክል አይደለም ወይም ቦዝኗል።',
        'That status change is not allowed from the current asset status.' => 'ካለው የንብረት ሁኔታ ወደዚህ ሁኔታ መቀየር አይፈቀድም።',
        'Please enter a brief reason for this status change.' => 'እባክዎ ለዚህ የሁኔታ ለውጥ አጭር ምክንያት ያስገቡ።',
        'This asset is already marked as disposed.' => 'ይህ ንብረት ቀድሞውኑ እንደተወገደ ተመዝግቧል።',
        'A pending disposal request already exists for this asset.' => 'ለዚህ ንብረት በመጠባበቅ ላይ ያለ የማስወገጃ ጥያቄ ቀድሞውኑ አለ።',
        'Select a valid disposal method.' => 'ትክክለኛ የማስወገጃ ዘዴ ይምረጡ።',
        'Provide a clear disposal justification (at least 10 characters).' => 'ግልጽ የማስወገጃ ምክንያት ያቅርቡ (ቢያንስ 10 ቁምፊዎች)።',

        // ManageLocationsAndCategoriesUseCase
        'Code must be 2–24 letters, numbers, dashes, or underscores (e.g. LAB-01).' => 'ኮዱ ከ2–24 ፊደላት፣ ቁጥሮች፣ ሰረዝ ወይም የግርጌ ሰረዝ መሆን አለበት (ለምሳሌ፡ LAB-01)።',
        'Code must be 2–24 letters, numbers, dashes, or underscores (e.g. IT-EQ).' => 'ኮዱ ከ2–24 ፊደላት፣ ቁጥሮች፣ ሰረዝ ወይም የግርጌ ሰረዝ መሆን አለበት (ለምሳሌ፡ IT-EQ)።',
        'Location name is required (max 140 characters).' => 'የቦታ ስም ያስፈልጋል (ከፍተኛው 140 ቁምፊዎች)።',
        'Select a valid location type.' => 'ትክክለኛ የቦታ ዓይነት ይምረጡ።',
        'Location was not found.' => 'መገኛ ቦታው አልተገኘም።',
        'Category name is required (max 120 characters).' => 'የምድብ ስም ያስፈልጋል (ከፍተኛው 120 ቁምፊዎች)።',
        'Default useful life must be between 1 and 1,200 months.' => 'ነባሪ የአገልግሎት ዘመን ከ1 እስከ 1,200 ወራት መሆን አለበት።',
        'Category was not found.' => 'ምድቡ አልተገኘም።',
        'A location with that code already exists.' => 'በዚህ ኮድ የተመዘገበ መገኛ ቦታ ቀድሞውኑ አለ።',
        'A category with that code already exists.' => 'በዚህ ኮድ የተመዘገበ ምድብ ቀድሞውኑ አለ።',
        'Invalid location code or duplicate entry.' => 'የተሳሳተ ወይም የተደገመ የቦታ ኮድ ነው።',
        'Invalid category code or duplicate entry.' => 'የተሳሳተ ወይም የተደገመ የምድብ ኮድ ነው።',

        // SystemOverviewReadModel — services
        'Identity database' => 'የመለያ ዳታቤዝ',
        'Primary MariaDB/MySQL reachability check' => 'ዋናው MariaDB/MySQL ግንኙነት ፍተሻ',
        'Probe failed' => 'ፍተሻው አልተሳካም',
        'Reachable' => 'ሊደረስበት የሚችል',
        'Unavailable' => 'አይገኝም',
        'Session storage' => 'የክፍለ ጊዜ ማከማቻ',
        'Private server-side session directory' => 'የግል ሰርቨር-ጎን ክፍለ ጊዜ ማውጫ',
        '30m idle · 8h max' => '30 ደቂቃ ዕረፍት · ከፍ. 8 ሰዓት',
        'Directory not writable' => 'ማውጫው ለመጻፍ ክፍት አይደለም',
        'Writable' => 'ሊጻፍበት የሚችል',
        'Authorization engine' => 'የፈቃድ መቆጣጠሪያ ሞተር',
        'Casbin default-deny policy evaluator' => 'የCasbin በነባሪ-ከልካይ ፖሊሲ ገምጋሚ',
        'Model missing' => 'ሞዴሉ አልተገኘም',
        'Model file unreadable' => 'የሞዴል ፋይሉ ሊነበብ አልቻለም',
        'Policy store unreadable' => 'የፖሊሲ ማከማቻው ሊነበብ አልቻለም',
        'Active' => 'ንቁ',
        'Transport security' => 'የግንኙነት ደኅንነት',
        'TLS detection on incoming PHP request' => 'በሚገቡ የPHP ጥያቄዎች ላይ የTLS ማረጋገጫ',
        'HTTPS active' => 'HTTPS ንቁ ነው',
        'Strict headers enabled' => 'ጥብቅ የደኅንነት ራስጌዎች ነቅተዋል',
        'Not detected' => 'አልተገኘም',
        'Required in production' => 'በቀጥታ አገልግሎት ላይ ግዴታ ነው',
        'HTTP (non-prod)' => 'HTTP (የሙከራ አካባቢ)',
        'Non-production mode' => 'የሙከራ / ልማት ሁኔታ',
        'Background jobs' => 'የጀርባ ተግባራት',
        'Queue worker and failure instrumentation' => 'የወረፋ ሠራተኛና የስህተት ክትትል',
        'Instrumentation pending' => 'ክትትል ገና አልተገጠመም',
        'Not monitored' => 'ክትትል አይደረግበትም',
        'Scheduled tasks' => 'በቀጠሮ የሚሠሩ ተግባራት',
        'Cron and recurring task heartbeat' => 'የCron እና ተደጋጋሚ ተግባራት ምልክት',
        'Integrations & APIs' => 'ውህደቶችና APIዎች',
        'SSMS, email, and webhook adapters' => 'SSMS፣ ኢሜይል እና ዌብሁክ አገናኞች',
        'No active probes wired' => 'ንቁ ፍተሻዎች አልተገናኙም',
        'Storage & backups' => 'ማከማቻና ምትኬዎች',
        'Quota usage and encrypted backup recency' => 'የቦታ አጠቃቀምና የተመሰጠረ ምትኬ ወቅታዊነት',
        'Verification pending' => 'ማረጋገጫ ይጠበቃል',

        // SystemOverviewReadModel — audit event labels & actors
        'Initial platform setup completed' => 'የመጀመሪያ ሥርዓት ዝግጅት ተጠናቀቀ',
        'Platform policy schema upgraded' => 'የሥርዓት ፖሊሲ መዋቅር ተሻሻለ',
        'Account sign-in succeeded' => 'ወደ መለያ መግባት ተሳካ',
        'Account sign-in denied' => 'ወደ መለያ መግባት ተከለከለ',
        'Role definition created' => 'የሚና መግለጫ ተፈጠረ',
        'Platform account created' => 'የሥርዓት መለያ ተፈጠረ',
        'Platform account updated' => 'የሥርዓት መለያ ዘመነ',
        'Platform account activated' => 'የሥርዓት መለያ ነቃ',
        'Platform account deactivated' => 'የሥርዓት መለያ ታገደ',
        'Account password reset' => 'የመለያ የይለፍ ቃል ታደሰ',
        'Anonymous / system' => 'ያልታወቀ / ሥርዓት',
        'Redacted identifier' => 'የተደበቀ መለያ',
        'Platform' => 'ሥርዓት',
        'Account' => 'መለያ',
        'Role' => 'ሚና',

        // SystemOverviewReadModel — alerts
        'Identity database unreachable' => 'የመለያ ዳታቤዝ ሊገኝ አልቻለም',
        'The connection probe failed for this request. Account counts and security audit events cannot be verified.' => 'ለዚህ ጥያቄ የግንኙነት ፍተሻው አልተሳካም። የመለያ ብዛትና የደኅንነት ኦዲት ክስተቶችን ማረጋገጥ አልተቻለም።',
        'Session storage is not writable' => 'የክፍለ ጊዜ ማከማቻው ለመጻፍ ክፍት አይደለም',
        'The private session directory failed the writability check. New sign-ins may fail closed.' => 'የግል ክፍለ ጊዜ ማውጫው የጽሑፍ ፈቃድ ፍተሻ አላለፈም። አዲስ መግቢያዎች ሊቋረጡ ይችላሉ።',
        'Authorization model file unavailable' => 'የፈቃድ ሞዴል ፋይል አይገኝም',
        'The Casbin model configuration could not be read from disk.' => 'የCasbin ሞዴል ቅንብር ከዲስክ ሊነበብ አልቻለም።',
        'HTTPS not detected in production' => 'በቀጥታ አገልግሎት ላይ HTTPS አልተገኘም',
        'PHP did not detect a secure HTTPS request flag. Verify the web server TLS configuration.' => 'PHP ደኅንነቱ የተጠበቀ HTTPS ጥያቄ አላገኘም። የድር ሰርቨሩን TLS ቅንብር ያረጋግጡ።',
        'Installation key is still configured' => 'የመጫኛ ቁልፉ አሁንም ተቀምጧል',
        'Clear QIDUS_INSTALL_KEY in private server configuration now that initial setup is complete.' => 'የመጀመሪያው ዝግጅት ስለተጠናቀቀ QIDUS_INSTALL_KEYን ከግል የሰርቨር ቅንብር ያስወግዱ።',
        'Security audit feed unavailable' => 'የደኅንነት ኦዲት መረጃ አይገኝም',
        'Recent technical events could not be loaded from security_audit_events.' => 'የቅርብ ጊዜ የቴክኒክ ክስተቶች ከsecurity_audit_events ሊጫኑ አልቻሉም።',
        'Review account security status in User accounts before restoring access.' => 'መዳረሻ ከመመለስዎ በፊት በተጠቃሚ መለያዎች ውስጥ የመለያውን ደኅንነት ይገምግሙ።',
        'One or more accounts or source buckets are currently throttled after repeated attempts.' => 'ከተደጋጋሚ ሙከራ በኋላ አንድ ወይም ከዚያ በላይ መለያዎች ወይም ምንጮች ለጊዜው ተገድበዋል።',
        'Elevated denied sign-in volume detected across the identity store in the last 24 hours.' => 'ባለፉት 24 ሰዓታት ውስጥ ከፍ ያለ የተከለከሉ የመግቢያ ሙከራዎች ተመዝግበዋል።',
        'Aggregate count from security_audit_events over the last 24 hours.' => 'ባለፉት 24 ሰዓታት ከsecurity_audit_events የተጠቃለለ ቁጥር።',
        'Only one active Super Administrator' => 'አንድ ንቁ ዋና አስተዳዳሪ ብቻ ነው ያለው',
        'Maintain an owner-approved, tested recovery procedure in case the sole administrator loses access.' => 'ብቸኛው አስተዳዳሪ መዳረሻ ቢያጣ የሚጠቀሙበት የተፈቀደና የተፈተነ የመመለሻ ሂደት ያዘጋጁ።',
        'APP_ENV is not set to production. Do not treat this instance as a live production environment.' => 'APP_ENV ወደ production አልተቀየረም። ይህን ሥርዓት እንደ ቀጥታ የሥራ አካባቢ አይጠቀሙበት።',

        // AssetDashboardReadModel — static attention strings
        'Asset register schema is not initialized yet' => 'የንብረት መዝገብ መዋቅር ገና አልተዘጋጀም',
        'Run the Asset department migration or ask your administrator to complete the 1.2.0 schema upgrade.' => 'የንብረት ክፍል ሽግግርን ያሂዱ ወይም አስተዳዳሪው የ1.2.0 ማሻሻያውን እንዲያጠናቅቅ ይጠይቁ።',
        'Marked under repair in the register; review maintenance progress before returning to service.' => 'በመዝገቡ ውስጥ በጥገና ላይ ተብሎ ተመልክቷል፤ ወደ አገልግሎት ከመመለስዎ በፊት የጥገናውን ሂደት ያረጋግጡ።',
        'Review condition and remaining service life during the next asset check.' => 'በቀጣዩ የንብረት ቆጠራ ወቅት ይዞታውንና ቀሪ የአገልግሎት ዘመኑን ይገምግሙ።',
        'Approver' => 'አጽዳቂ',
        'Awaiting approval' => 'ማጽደቅ ይጠባበቃል',
        'production' => 'ቀጥታ (production)',
        'development' => 'ልማት (development)',
        'staging' => 'ሙከራ (staging)',
        'testing' => 'ፍተሻ (testing)',

        // Role descriptions stored in DB
        'Technical account and platform identity administration only' => 'የቴክኒክ መለያና የሥርዓት ማንነት አስተዳደር ብቻ',
        'Asset & Inventory department manager — dedicated Asset workspace only (no Finance or System Administration access)' => 'የንብረትና ክምችት ክፍል ኃላፊ — ለንብረት ክፍል ብቻ የተወሰነ መዳረሻ (የፋይናንስ ወይም የሥርዓት አስተዳደር መዳረሻ የለውም)',

        // Fixed assets lifecycle (v1.4.0) validation messages
        'Select a valid custody movement type (assign, transfer, or return).' => 'ትክክለኛ የኃላፊነት እንቅስቃሴ ዓይነት ይምረጡ (ምደባ፣ ዝውውር ወይም መመለስ)።',
        'Select an asset for this custody movement.' => 'ለዚህ የኃላፊነት እንቅስቃሴ ንብረት ይምረጡ።',
        'Select a valid condition at handover.' => 'በርክክብ ወቅት ትክክለኛ የንብረት ሁኔታ ይምረጡ።',
        'Handover date (Ethiopian calendar, DD/MM/YYYY) is required.' => 'የርክክብ ቀን (በኢትዮጵያ ዘመን አቆጣጠር ቀን/ወር/ዓመት) ያስፈልጋል።',
        'Expected return date cannot be earlier than the handover date.' => 'የሚጠበቀው የመመለሻ ቀን ከርክክብ ቀን ሊቀድም አይችልም።',
        'Enter the recipient custodian or department contact name.' => 'የተረካቢውን ወይም የክፍሉን ተጠሪ ስም ያስገቡ።',
        'Specify a destination custodian or location for the transfer.' => 'ለዝውውሩ መድረሻ ተረካቢ ወይም ቦታ ይግለጹ።',
        'Provide a brief transfer reason (at least 3 characters).' => 'ለዚህ ዝውውር አጭር ምክንያት ያቅርቡ (ቢያንስ 3 ፊደላት)።',
        'Select an active destination location.' => 'ንቁ የሆነ መድረሻ መገኛ ቦታ ይምረጡ።',
        'Disposed assets cannot be assigned, transferred, or returned.' => 'የተወገዱ ንብረቶች ሊመደቡ፣ ሊዛወሩ ወይም ሊመለሱ አይችሉም።',
        'Retired assets cannot be assigned or transferred.' => 'የተገለሉ ንብረቶች ሊመደቡ ወይም ሊዛወሩ አይችሉም።',
        'Transfer must change the custodian or the location.' => 'ዝውውር ተረካቢውን ወይም መገኛ ቦታውን መለወጥ አለበት።',
        'This asset is already unassigned. Choose a destination store location to record a return.' => 'ይህ ንብረት ቀድሞውኑ አልተመደበም። መመለስ ለመመዝገብ መድረሻ መጋዘን ይምረጡ።',
        'Enter the name of the person acknowledging the handover.' => 'ርክክቡን የሚያረጋግጠውን ሰው ስም ያስገቡ።',
        'Custody record was not found.' => 'የኃላፊነት መዝገቡ አልተገኘም።',
        'This custody handover has already been acknowledged and cannot be modified.' => 'ይህ የኃላፊነት ርክክብ አስቀድሞ ተረጋግጧል፤ ሊቀየር አይችልም።',
        'Select an asset for this maintenance record.' => 'ለዚህ የጥገና መዝገብ ንብረት ይምረጡ።',
        'Enter a short maintenance title (3 to 180 characters).' => 'አጭር የጥገና ርዕስ ያስገቡ (ከ3 እስከ 180 ፊደላት)።',
        'Describe the issue or service scope (at least 5 characters).' => 'ችግሩን ወይም የአገልግሎቱን ወሰን ይግለጹ (ቢያንስ 5 ፊደላት)።',
        'Select a valid priority level.' => 'ትክክለኛ የቅድሚያ ደረጃ ይምረጡ።',
        'Reported date (Ethiopian calendar, DD/MM/YYYY) is required.' => 'ሪፖርት የተደረገበት ቀን (በኢትዮጵያ ዘመን አቆጣጠር ቀን/ወር/ዓመት) ያስፈልጋል።',
        'Maintenance cannot be logged for a disposed asset.' => 'ለተወገደ ንብረት የጥገና መዝገብ መክፈት አይቻልም።',
        'Maintenance record was not found.' => 'የጥገና መዝገቡ አልተገኘም።',
        'That maintenance status change is not allowed from the current state.' => 'ይህ የጥገና ሁኔታ ለውጥ ከአሁኑ ሁኔታ አይፈቀድም።',
        'Please enter a brief note for this maintenance update (at least 3 characters).' => 'ለዚህ የጥገና ማሻሻያ አጭር ማስታወሻ ያስገቡ (ቢያንስ 3 ፊደላት)።',
        'Completion date cannot be earlier than the reported date.' => 'የማጠናቀቂያ ቀን ሪፖርት ከተደረገበት ቀን ሊቀድም አይችልም።',
        'Select a valid decision (approve, reject, or cancel).' => 'ትክክለኛ ውሳኔ ይምረጡ (አጽድቅ፣ ውድቅ አድርግ ወይም ሰርዝ)።',
        'Provide a rejection reason (at least 5 characters).' => 'ውድቅ የተደረገበትን ምክንያት ያቅርቡ (ቢያንስ 5 ፊደላት)።',
        'Decision note must be 2,000 characters or fewer.' => 'የውሳኔ ማስታወሻው ከ2,000 ፊደላት መብለጥ የለበትም።',
        'Approval request was not found.' => 'የማጽደቂያ ጥያቄው አልተገኘም።',
        'This request has already been decided and cannot be changed.' => 'በዚህ ጥያቄ ላይ አስቀድሞ ውሳኔ ተሰጥቷል፤ ሊቀየር አይችልም።',
        'Linked asset record was not found.' => 'የተያያዘው የንብረት መዝገብ አልተገኘም።',
        'The linked asset is already marked as disposed.' => 'የተያያዘው ንብረት አስቀድሞ እንደ ተወገደ ተመዝግቧል።',
        'The linked asset cannot be disposed from its current status.' => 'የተያያዘው ንብረት ከአሁኑ ሁኔታው ሊወገድ አይችልም።',
    ],

    'patterns' => [
        [
            'regex' => '/\AEthiopian year must be between (\d+) and (\d+)\.\z/',
            'replace' => 'የኢትዮጵያ ዓመተ ምሕረት ከ:1 እስከ :2 መሆን አለበት።',
        ],
        [
            'regex' => '/\AInvalid day (\d+) for Ethiopian month (\d{2}\/\d{4}) \(max (\d+)\)\.\z/',
            'replace' => 'ለ:2 የኢትዮጵያ ወር ቀን :1 ትክክል አይደለም (ከፍተኛው :3 ቀን ነው)።',
        ],
        [
            'regex' => '/\AWarranty expiry: (.+)\z/',
            'replace' => 'የዋስትና ማብቂያ ቀን፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\AResidual value: (.+)\z/',
            'replace' => 'ቀሪ ዋጋ፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\AOpening accumulated depreciation: (.+)\z/',
            'replace' => 'የመክፈቻ የተጠራቀመ እርጅና፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\AYou can register up to (\d+) lines per submission\.\z/',
            'replace' => 'በአንድ ጊዜ እስከ :1 መስመሮች ብቻ መመዝገብ ይችላሉ።',
        ],
        [
            'regex' => '/\ALine (\d+): Asset name is required \(max 180 characters\)\.\z/',
            'replace' => 'መስመር :1፡ የንብረት ስም ያስፈልጋል (ከፍተኛው 180 ቁምፊዎች)።',
        ],
        [
            'regex' => '/\ALine (\d+): Quantity must be between 1 and (\d+)\.\z/',
            'replace' => 'መስመር :1፡ ብዛት ከ1 እስከ :2 መሆን አለበት።',
        ],
        [
            'regex' => '/\ALine (\d+): Unit cost — (.+)\z/u',
            'replace' => 'መስመር :1፡ የአንዱ ዋጋ — :2',
            'nested' => [2],
        ],
        [
            'regex' => '/\ALine (\d+): Unit cost cannot be lower than the residual value\.\z/',
            'replace' => 'መስመር :1፡ የአንዱ ዋጋ ከቀሪ ዋጋው ሊያንስ አይችልም።',
        ],
        [
            'regex' => '/\AOpening accumulated depreciation cannot exceed Line (\d+)\'s unit cost\.\z/',
            'replace' => 'የመክፈቻ የተጠራቀመ እርጅና ከመስመር :1 የአንዱ ዋጋ ሊበልጥ አይችልም።',
        ],
        [
            'regex' => '/\ALine (\d+): Selected location is invalid or inactive\.\z/',
            'replace' => 'መስመር :1፡ የተመረጠው መገኛ ቦታ ትክክል አይደለም ወይም ቦዝኗል።',
        ],
        [
            'regex' => '/\ALine (\d+): Enter a serial number only when quantity is 1 \(so each unit stays unique\)\.\z/',
            'replace' => 'መስመር :1፡ እያንዳንዱ እቃ ልዩ ሆኖ እንዲቆይ ሴሪያል ቁጥር የሚገባው ብዛት 1 ሲሆን ብቻ ነው።',
        ],
        [
            'regex' => '/\AA single registration can issue at most (\d+) assets \(currently (\d+)\)\.\z/',
            'replace' => 'በአንድ ምዝገባ ቢበዛ :1 ንብረቶችን መመዝገብ ይቻላል (አሁን :2)።',
        ],
        [
            'regex' => '/\ACannot deactivate "(.+)" while (\d+) non-disposed asset\(s\) are still assigned here\. Move those assets first\.\z/',
            'replace' => ':2 ያልተወገዱ ንብረቶች አሁንም በ":1" ውስጥ ስላሉ ማቦዘን አይቻልም። መጀመሪያ ንብረቶቹን ወደ ሌላ ቦታ ያዛውሩ።',
        ],
        // SystemOverviewReadModel dynamic strings
        [
            'regex' => '/\A(\d+) ms · (.+)\z/u',
            'replace' => ':1 ሚ.ሰ. · :2',
        ],
        [
            'regex' => '/\A(\d+) ms\z/',
            'replace' => ':1 ሚ.ሰ.',
        ],
        [
            'regex' => '/\A([\d,]+) polic(?:y|ies) · ([\d,]+) assignments?\z/u',
            'replace' => ':1 ፖሊሲዎች · :2 ምደባዎች',
        ],
        [
            'regex' => '/\AAccount #(\d+)\z/',
            'replace' => 'መለያ #:1',
        ],
        [
            'regex' => '/\ARole: (.+)\z/',
            'replace' => 'ሚና፡ :1',
        ],
        [
            'regex' => '/\A([\d,]+) accounts? (?:is|are) locked\z/',
            'replace' => ':1 መለያ(ዎች) ተቆልፈዋል',
        ],
        [
            'regex' => '/\A([\d,]+) active sign-in rate-limit blocks?\z/',
            'replace' => ':1 ንቁ የመግቢያ ገደብ እገዳ(ዎች)',
        ],
        [
            'regex' => '/\A([\d,]+) denied sign-in attempts? in 24h\z/',
            'replace' => 'ባለፉት 24 ሰዓታት :1 የተከለከለ የመግቢያ ሙከራ',
        ],
        [
            'regex' => '/\ANon-production environment \((.+)\)\z/',
            'replace' => 'የሙከራ / ልማት አካባቢ (:1)',
        ],
        // AssetDashboardReadModel dynamic strings
        [
            'regex' => '/\A(\d+) min\z/',
            'replace' => ':1 ደቂቃ',
        ],
        [
            'regex' => '/\A(\d+) h\z/',
            'replace' => ':1 ሰዓት',
        ],
        [
            'regex' => '/\A(\d+) d\z/',
            'replace' => ':1 ቀን',
        ],
        [
            'regex' => '/\A(\d+) disposal requests? awaiting approval — (.+)\z/u',
            'replace' => 'ማጽደቅ የሚጠባበቅ :1 የማስወገጃ ጥያቄ — :2',
        ],
        [
            'regex' => '/\A(\d+) disposal requests? awaiting approval\z/',
            'replace' => 'ማጽደቅ የሚጠባበቅ :1 የማስወገጃ ጥያቄ',
        ],
        [
            'regex' => '/\A(\d+) retired assets? remains? in the register until disposal is approved\.\z/',
            'replace' => 'ማስወገድ እስኪጸድቅ :1 የተገለለ ንብረት በመዝገቡ ውስጥ ይቆያል።',
        ],
        [
            'regex' => '/\A(\d+) assets? under repair — (.+)\z/u',
            'replace' => 'በጥገና ላይ ያለ :1 ንብረት — :2',
        ],
        [
            'regex' => '/\A(\d+) assets? under repair\z/',
            'replace' => 'በጥገና ላይ ያለ :1 ንብረት',
        ],
        [
            'regex' => '/\AMost recently updated: (.+)\.\z/',
            'replace' => 'መጨረሻ የዘመነው፡ :1።',
        ],
        [
            'regex' => '/\A(\d+) fully depreciated assets? still on the register\z/',
            'replace' => 'እርጅናው ሙሉ በሙሉ የተጠናቀቀ :1 ንብረት አሁንም በመዝገቡ ላይ አለ',
        ],
        [
            'regex' => '/\A(\d+) currently marked retired; retired records stay in the register until disposal is approved\.\z/',
            'replace' => ':1 በአሁኑ ጊዜ የተገለለ ተብሎ ተመዝግቧል፤ የተገለሉ መዝገቦች ማስወገድ እስኪጸድቅ በመዝገቡ ውስጥ ይቆያሉ።',
        ],
        [
            'regex' => '/\AExpected return date: (.+)\z/',
            'replace' => 'የሚጠበቅ የመመለሻ ቀን፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\AEstimated cost: (.+)\z/',
            'replace' => 'የተገመተ ወጪ፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\AActual cost: (.+)\z/',
            'replace' => 'ትክክለኛ ወጪ፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\ACompletion date: (.+)\z/',
            'replace' => 'የማጠናቀቂያ ቀን፡ :1',
            'nested' => [1],
        ],
        [
            'regex' => '/\AFinal disposal date: (.+)\z/',
            'replace' => 'የመጨረሻ የማስወገድ ቀን፡ :1',
            'nested' => [1],
        ],
    ],
];
