<?php
/**
 * India Location Data Seeder
 * Seeds: countries, states, districts, talukas
 * Run: php database/seeds/seed_india_locations.php
 */

require_once __DIR__ . '/../../app/Config/database.php';

$db = getDB();

echo "Starting India Location Seeder...\n";

// ============================================================
// COUNTRY
// ============================================================
$db->exec("DELETE FROM talukas");
$db->exec("DELETE FROM districts");
$db->exec("DELETE FROM states");
$db->exec("DELETE FROM countries");
$db->exec("ALTER TABLE countries AUTO_INCREMENT = 1");
$db->exec("ALTER TABLE states AUTO_INCREMENT = 1");
$db->exec("ALTER TABLE districts AUTO_INCREMENT = 1");
$db->exec("ALTER TABLE talukas AUTO_INCREMENT = 1");

$db->exec("INSERT INTO countries (id, name) VALUES (1, 'India')");
echo "✓ Country inserted\n";

// ============================================================
// STATES (36 States + UTs)
// ============================================================
$states = [
    'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh',
    'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jharkhand',
    'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Manipur',
    'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Punjab',
    'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura',
    'Uttar Pradesh', 'Uttarakhand', 'West Bengal',
    // Union Territories
    'Andaman and Nicobar Islands', 'Chandigarh',
    'Dadra and Nagar Haveli and Daman and Diu', 'Delhi',
    'Jammu and Kashmir', 'Ladakh', 'Lakshadweep', 'Puducherry',
];

$stmtState = $db->prepare("INSERT INTO states (country_id, name) VALUES (1, ?)");
$stateIds  = [];
foreach ($states as $state) {
    $stmtState->execute([$state]);
    $stateIds[$state] = (int)$db->lastInsertId();
}
echo "✓ " . count($states) . " States inserted\n";

// ============================================================
// DISTRICTS (full list per state)
// ============================================================
$districtData = [
    'Andhra Pradesh' => [
        'Alluri Sitharama Raju','Anakapalli','Anantapur','Bapatla','Chittoor',
        'East Godavari','Eluru','Guntur','Kadapa','Kakinada','Krishna',
        'Kurnool','Nandyal','NTR','Palnadu','Prakasam','Sri Sathya Sai',
        'Srikakulam','Tirupati','Visakhapatnam','Vizianagaram','West Godavari',
    ],
    'Arunachal Pradesh' => [
        'Anjaw','Changlang','Dibang Valley','East Kameng','East Siang','Kamle',
        'Kra Daadi','Kurung Kumey','Lepa Rada','Lohit','Longding',
        'Lower Dibang Valley','Lower Siang','Lower Subansiri','Namsai',
        'Pakke Kessang','Papum Pare','Shi Yomi','Siang','Tawang','Tirap',
        'Upper Siang','Upper Subansiri','West Kameng','West Siang',
    ],
    'Assam' => [
        'Bajali','Baksa','Barpeta','Biswanath','Bongaigaon','Cachar',
        'Charaideo','Chirang','Darrang','Dhemaji','Dhubri','Dibrugarh',
        'Dima Hasao','Goalpara','Golaghat','Hailakandi','Hojai','Jorhat',
        'Kamrup','Kamrup Metropolitan','Karbi Anglong','Karimganj','Kokrajhar',
        'Lakhimpur','Majuli','Morigaon','Nagaon','Nalbari','Sivasagar',
        'Sonitpur','South Salmara-Mankachar','Tamulpur','Tinsukia','Udalguri',
        'West Karbi Anglong',
    ],
    'Bihar' => [
        'Araria','Arwal','Aurangabad','Banka','Begusarai','Bhagalpur',
        'Bhojpur','Buxar','Darbhanga','East Champaran','Gaya','Gopalganj',
        'Jamui','Jehanabad','Kaimur','Katihar','Khagaria','Kishanganj',
        'Lakhisarai','Madhepura','Madhubani','Munger','Muzaffarpur','Nalanda',
        'Nawada','Patna','Purnia','Rohtas','Saharsa','Samastipur','Saran',
        'Sheikhpura','Sheohar','Sitamarhi','Siwan','Supaul','Vaishali',
        'West Champaran',
    ],
    'Chhattisgarh' => [
        'Balod','Baloda Bazar','Balrampur','Bastar','Bemetara','Bijapur',
        'Bilaspur','Dantewada','Dhamtari','Durg','Gariaband',
        'Gaurela-Pendra-Marwahi','Janjgir-Champa','Jashpur','Kabirdham',
        'Kanker','Kondagaon','Korba','Koriya','Mahasamund','Manendragarh',
        'Mohla-Manpur','Mungeli','Narayanpur','Raigarh','Raipur',
        'Rajnandgaon','Sakti','Sarangarh-Bilaigarh','Sukma','Surajpur','Surguja',
    ],
    'Goa' => ['North Goa','South Goa'],
    'Gujarat' => [
        'Ahmedabad','Amreli','Anand','Aravalli','Banaskantha','Bharuch',
        'Bhavnagar','Botad','Chhota Udaipur','Dahod','Dang',
        'Devbhoomi Dwarka','Gandhinagar','Gir Somnath','Jamnagar','Junagadh',
        'Kheda','Kutch','Mahisagar','Mehsana','Morbi','Narmada','Navsari',
        'Panchmahal','Patan','Porbandar','Rajkot','Sabarkantha','Surat',
        'Surendranagar','Tapi','Vadodara','Valsad',
    ],
    'Haryana' => [
        'Ambala','Bhiwani','Charkhi Dadri','Faridabad','Fatehabad','Gurugram',
        'Hisar','Jhajjar','Jind','Kaithal','Karnal','Kurukshetra',
        'Mahendragarh','Nuh','Palwal','Panchkula','Panipat','Rewari',
        'Rohtak','Sirsa','Sonipat','Yamunanagar',
    ],
    'Himachal Pradesh' => [
        'Bilaspur','Chamba','Hamirpur','Kangra','Kinnaur','Kullu',
        'Lahaul and Spiti','Mandi','Shimla','Sirmaur','Solan','Una',
    ],
    'Jharkhand' => [
        'Bokaro','Chatra','Deoghar','Dhanbad','Dumka','East Singhbhum',
        'Garhwa','Giridih','Godda','Gumla','Hazaribagh','Jamtara',
        'Khunti','Koderma','Latehar','Lohardaga','Pakur','Palamu',
        'Ramgarh','Ranchi','Sahibganj','Seraikela Kharsawan','Simdega',
        'West Singhbhum',
    ],
    'Karnataka' => [
        'Bagalkot','Ballari','Belagavi','Bengaluru Rural','Bengaluru Urban',
        'Bidar','Chamarajanagar','Chikkaballapur','Chikkamagaluru','Chitradurga',
        'Dakshina Kannada','Davanagere','Dharwad','Gadag','Hassan','Haveri',
        'Kalaburagi','Kodagu','Kolar','Koppal','Mandya','Mysuru','Raichur',
        'Ramanagara','Shivamogga','Tumakuru','Udupi','Uttara Kannada',
        'Vijayapura','Yadgir',
    ],
    'Kerala' => [
        'Alappuzha','Ernakulam','Idukki','Kannur','Kasaragod','Kollam',
        'Kottayam','Kozhikode','Malappuram','Palakkad','Pathanamthitta',
        'Thiruvananthapuram','Thrissur','Wayanad',
    ],
    'Madhya Pradesh' => [
        'Agar Malwa','Alirajpur','Anuppur','Ashoknagar','Balaghat','Barwani',
        'Betul','Bhind','Bhopal','Burhanpur','Chhatarpur','Chhindwara',
        'Damoh','Datia','Dewas','Dhar','Dindori','Guna','Gwalior','Harda',
        'Narmadapuram','Indore','Jabalpur','Jhabua','Katni','Khandwa',
        'Khargone','Mandla','Mandsaur','Morena','Narsinghpur','Neemuch',
        'Niwari','Panna','Raisen','Rajgarh','Ratlam','Rewa','Sagar','Satna',
        'Sehore','Seoni','Shahdol','Shajapur','Sheopur','Shivpuri','Sidhi',
        'Singrauli','Tikamgarh','Ujjain','Umaria','Vidisha',
    ],
    'Maharashtra' => [
        'Ahmednagar','Akola','Amravati','Aurangabad (Chhatrapati Sambhajinagar)',
        'Beed','Bhandara','Buldhana','Chandrapur','Dhule','Gadchiroli',
        'Gondia','Hingoli','Jalgaon','Jalna','Kolhapur','Latur',
        'Mumbai City','Mumbai Suburban','Nagpur','Nanded','Nandurbar',
        'Nashik','Osmanabad (Dharashiv)','Palghar','Parbhani','Pune',
        'Raigad','Ratnagiri','Sangli','Satara','Sindhudurg','Solapur',
        'Thane','Wardha','Washim','Yavatmal',
    ],
    'Manipur' => [
        'Bishnupur','Chandel','Churachandpur','Imphal East','Imphal West',
        'Jiribam','Kakching','Kamjong','Kangpokpi','Noney','Pherzawl',
        'Senapati','Tamenglong','Tengnoupal','Thoubal','Ukhrul',
    ],
    'Meghalaya' => [
        'East Garo Hills','East Jaintia Hills','East Khasi Hills',
        'Eastern West Khasi Hills','North Garo Hills','Ri Bhoi',
        'South Garo Hills','South West Garo Hills','South West Khasi Hills',
        'West Garo Hills','West Jaintia Hills','West Khasi Hills',
    ],
    'Mizoram' => [
        'Aizawl','Champhai','Hnahthial','Khawzawl','Kolasib','Lawngtlai',
        'Lunglei','Mamit','Saiha','Saitual','Serchhip',
    ],
    'Nagaland' => [
        'Chumoukedima','Dimapur','Kiphire','Kohima','Longleng','Mokokchung',
        'Mon','Niuland','Noklak','Peren','Phek','Shamator','Tseminyu',
        'Tuensang','Wokha','Zunheboto',
    ],
    'Odisha' => [
        'Angul','Balangir','Balasore','Bargarh','Bhadrak','Boudh','Cuttack',
        'Debagarh','Dhenkanal','Gajapati','Ganjam','Jagatsinghpur','Jajpur',
        'Jharsuguda','Kalahandi','Kandhamal','Kendrapara','Kendujhar',
        'Khordha','Koraput','Malkangiri','Mayurbhanj','Nabarangpur',
        'Nayagarh','Nuapada','Puri','Rayagada','Sambalpur','Sonepur',
        'Sundargarh',
    ],
    'Punjab' => [
        'Amritsar','Barnala','Bathinda','Faridkot','Fatehgarh Sahib',
        'Fazilka','Ferozepur','Gurdaspur','Hoshiarpur','Jalandhar',
        'Kapurthala','Ludhiana','Mansa','Moga','Sri Muktsar Sahib',
        'Nawanshahr','Pathankot','Patiala','Rupnagar',
        'Sahibzada Ajit Singh Nagar','Sangrur','Tarn Taran',
    ],
    'Rajasthan' => [
        'Ajmer','Alwar','Banswara','Baran','Barmer','Bharatpur','Bhilwara',
        'Bikaner','Bundi','Chittorgarh','Churu','Dausa','Dholpur',
        'Dungarpur','Hanumangarh','Jaipur','Jaisalmer','Jalore','Jhalawar',
        'Jhunjhunu','Jodhpur','Karauli','Kota','Nagaur','Pali','Pratapgarh',
        'Rajsamand','Sawai Madhopur','Sikar','Sirohi','Sri Ganganagar',
        'Tonk','Udaipur',
    ],
    'Sikkim' => [
        'East Sikkim','North Sikkim','Pakyong','Soreng','South Sikkim','West Sikkim',
    ],
    'Tamil Nadu' => [
        'Ariyalur','Chengalpattu','Chennai','Coimbatore','Cuddalore',
        'Dharmapuri','Dindigul','Erode','Kallakurichi','Kanchipuram',
        'Kanyakumari','Karur','Krishnagiri','Madurai','Mayiladuthurai',
        'Nagapattinam','Namakkal','Nilgiris','Perambalur','Pudukkottai',
        'Ramanathapuram','Ranipet','Salem','Sivaganga','Tenkasi','Thanjavur',
        'Theni','Thoothukudi','Tiruchirappalli','Tirunelveli','Tirupathur',
        'Tiruppur','Tiruvallur','Tiruvannamalai','Tiruvarur','Vellore',
        'Villupuram','Virudhunagar',
    ],
    'Telangana' => [
        'Adilabad','Bhadradri Kothagudem','Hanumakonda','Hyderabad','Jagtial',
        'Jangaon','Jayashankar Bhupalpally','Jogulamba Gadwal','Kamareddy',
        'Karimnagar','Khammam','Kumuram Bheem','Mahabubabad','Mahabubnagar',
        'Mancherial','Medak','Medchal-Malkajgiri','Mulugu','Nagarkurnool',
        'Nalgonda','Narayanpet','Nirmal','Nizamabad','Peddapalli',
        'Rajanna Sircilla','Rangareddy','Sangareddy','Siddipet','Suryapet',
        'Vikarabad','Wanaparthy','Warangal','Yadadri Bhuvanagiri',
    ],
    'Tripura' => [
        'Dhalai','Gomati','Khowai','North Tripura','Sepahijala',
        'South Tripura','Unakoti','West Tripura',
    ],
    'Uttar Pradesh' => [
        'Agra','Aligarh','Ambedkar Nagar','Amethi','Amroha','Auraiya',
        'Ayodhya','Azamgarh','Baghpat','Bahraich','Ballia','Balrampur',
        'Banda','Barabanki','Bareilly','Basti','Bhadohi','Bijnor','Budaun',
        'Bulandshahr','Chandauli','Chitrakoot','Deoria','Etah','Etawah',
        'Farrukhabad','Fatehpur','Firozabad','Gautam Buddha Nagar',
        'Ghaziabad','Ghazipur','Gonda','Gorakhpur','Hamirpur','Hapur',
        'Hardoi','Hathras','Jalaun','Jaunpur','Jhansi','Kannauj',
        'Kanpur Dehat','Kanpur Nagar','Kasganj','Kaushambi','Kheri',
        'Kushinagar','Lalitpur','Lucknow','Maharajganj','Mahoba','Mainpuri',
        'Mathura','Mau','Meerut','Mirzapur','Moradabad','Muzaffarnagar',
        'Pilibhit','Pratapgarh','Prayagraj','Raebareli','Rampur','Saharanpur',
        'Sambhal','Sant Kabir Nagar','Shahjahanpur','Shamli','Shravasti',
        'Siddharthnagar','Sitapur','Sonbhadra','Sultanpur','Unnao','Varanasi',
    ],
    'Uttarakhand' => [
        'Almora','Bageshwar','Chamoli','Champawat','Dehradun','Haridwar',
        'Nainital','Pauri Garhwal','Pithoragarh','Rudraprayag',
        'Tehri Garhwal','Udham Singh Nagar','Uttarkashi',
    ],
    'West Bengal' => [
        'Alipurduar','Bankura','Birbhum','Cooch Behar','Dakshin Dinajpur',
        'Darjeeling','Hooghly','Howrah','Jalpaiguri','Jhargram','Kalimpong',
        'Kolkata','Malda','Murshidabad','Nadia','North 24 Parganas',
        'Paschim Bardhaman','Paschim Medinipur','Purba Bardhaman',
        'Purba Medinipur','Purulia','South 24 Parganas','Uttar Dinajpur',
    ],
    // Union Territories
    'Andaman and Nicobar Islands' => [
        'Nicobar','North and Middle Andaman','South Andaman',
    ],
    'Chandigarh' => ['Chandigarh'],
    'Dadra and Nagar Haveli and Daman and Diu' => [
        'Dadra and Nagar Haveli','Daman','Diu',
    ],
    'Delhi' => [
        'Central Delhi','East Delhi','New Delhi','North Delhi',
        'North East Delhi','North West Delhi','Shahdara',
        'South Delhi','South East Delhi','South West Delhi','West Delhi',
    ],
    'Jammu and Kashmir' => [
        'Anantnag','Bandipora','Baramulla','Budgam','Doda','Ganderbal',
        'Jammu','Kathua','Kishtwar','Kulgam','Kupwara','Poonch','Pulwama',
        'Rajouri','Ramban','Reasi','Samba','Shopian','Srinagar','Udhampur',
    ],
    'Ladakh' => ['Kargil','Leh'],
    'Lakshadweep' => ['Lakshadweep'],
    'Puducherry' => ['Karaikal','Mahe','Puducherry','Yanam'],
];

$stmtDistrict = $db->prepare("INSERT INTO districts (state_id, name) VALUES (?, ?)");
$districtIds  = [];
$districtCount = 0;
foreach ($districtData as $stateName => $districts) {
    $stateId = $stateIds[$stateName] ?? null;
    if (!$stateId) { echo "WARNING: State not found: $stateName\n"; continue; }
    foreach ($districts as $district) {
        $stmtDistrict->execute([$stateId, $district]);
        $districtIds[$stateName][$district] = (int)$db->lastInsertId();
        $districtCount++;
    }
}
echo "✓ {$districtCount} Districts inserted\n";

// ============================================================
// TALUKAS (comprehensive list for all major states)
// ============================================================
$talukaData = [];

// Maharashtra - All districts with talukas
$talukaData['Maharashtra'] = [
    'Ahmednagar' => [
        'Akole','Jamkhed','Karjat','Kopargaon','Nagar','Nevasa',
        'Parner','Pathardi','Rahata','Rahuri','Sangamner',
        'Shevgaon','Shrigonda','Shrirampur',
    ],
    'Akola' => ['Akola','Akot','Balapur','Barshitakli','Murtijapur','Patur','Telhara'],
    'Amravati' => [
        'Achalpur','Amravati','Anjangaon Surji','Chandur Bazar',
        'Chandur Railway','Chikhaldara','Daryapur','Dhamangaon Railway',
        'Dharni','Morshi','Nandgaon Khandeshwar','Teosa','Warud',
    ],
    'Aurangabad (Chhatrapati Sambhajinagar)' => [
        'Aurangabad','Gangapur','Kannad','Khuldabad','Paithan',
        'Phulambri','Silod','Soegaon','Vaijapur',
    ],
    'Beed' => [
        'Ambejogai','Ashti','Beed','Dharur','Georai','Kaij',
        'Manjlegaon','Parli','Patoda','Shirur Kasar','Wadwani',
    ],
    'Bhandara' => ['Bhandara','Lakhandur','Lakhani','Mohadi','Pauni','Sakoli','Tumsar'],
    'Buldhana' => [
        'Buldana','Chikhli','Deolgaon Raja','Jalgaon Jamod','Khamgaon',
        'Lonar','Malkapur','Mehkar','Motala','Nandura','Sangrampur','Shegaon','Sindkhed Raja',
    ],
    'Chandrapur' => [
        'Ballarpur','Bhadravati','Brahmapuri','Chandrapur','Chimur',
        'Gondpipri','Jiwati','Korpana','Mul','Nagbhid','Pombhurna',
        'Rajura','Sawali','Sindewahi','Warora',
    ],
    'Dhule' => ['Dhule','Sakri','Shindkheda','Shirpur'],
    'Gadchiroli' => [
        'Aheri','Armori','Bhamragad','Chamorshi','Desaiganj','Dhanora',
        'Etapalli','Gadchiroli','Korchi','Kurkheda','Mulchera','Sironcha',
    ],
    'Gondia' => ['Amgaon','Arjuni Morgaon','Deori','Gondia','Goregaon','Sadak Arjuni','Salekasa','Tirora'],
    'Hingoli' => ['Aundha Nagnath','Basmath','Hingoli','Kalamnuri','Sengaon'],
    'Jalgaon' => [
        'Amalner','Bhadgaon','Bhusawal','Bodwad','Chalisgaon','Chopda',
        'Dharangaon','Erandol','Jalgaon','Jamner','Muktainagar',
        'Pachora','Parola','Raver','Yawal',
    ],
    'Jalna' => ['Ambad','Badnapur','Bhokardan','Ghansawangi','Jafferabad','Jalna','Mantha','Partur'],
    'Kolhapur' => [
        'Ajara','Bavada','Bhudargad','Chandgad','Gadhinglaj','Hatkanangle',
        'Kagal','Karvir','Panhala','Radhanagari','Shahuwadi','Shirol',
    ],
    'Latur' => [
        'Ahmadpur','Ausa','Chakur','Deoni','Jalkot','Latur','Nilanga',
        'Renapur','Shirur Anantpal','Udgir',
    ],
    'Mumbai City' => ['Wards A-T'],
    'Mumbai Suburban' => ['Andheri','Borivali','Kurla'],
    'Nagpur' => [
        'Bhiwapur','Hingna','Kalmeshwar','Kamptee','Katol','Kuhi',
        'Mauda','Nagpur Rural','Nagpur Urban','Narkhed','Parseoni',
        'Ramtek','Savner','Umred',
    ],
    'Nanded' => [
        'Ardhapur','Biloli','Bhokar','Deglur','Dharmabad','Hadgaon',
        'Himayatnagar','Kandhar','Kinwat','Loha','Mahoor','Mudkhed',
        'Mukhed','Naigaon','Nanded','Umri',
    ],
    'Nandurbar' => ['Akkalkuwa','Akrani','Nandurbar','Nawapur','Shahada','Taloda'],
    'Nashik' => [
        'Baglan','Chandvad','Deola','Dindori','Igatpuri','Kalwan',
        'Malegaon','Nandgaon','Nashik','Niphad','Peint','Sinnar',
        'Surgana','Trimbakeshwar','Yeola',
    ],
    'Osmanabad (Dharashiv)' => ['Bhoom','Kalamb','Lohara','Osmanabad','Paranda','Tuljapur','Umarga','Washi'],
    'Palghar' => ['Dahanu','Jawhar','Mokhada','Palghar','Talasari','Vasai','Vikramgad','Wada'],
    'Parbhani' => ['Gangakhed','Jintur','Manwath','Palam','Parbhani','Pathri','Purna','Sailu','Sonpeth'],
    'Pune' => [
        'Ambegaon','Baramati','Bhor','Daund','Haveli','Indapur',
        'Junnar','Khed','Maval','Mulshi','Purandar','Shirur',
        'Velhe',
    ],
    'Raigad' => [
        'Alibag','Karjat','Khalapur','Mahad','Mangaon','Mhasla',
        'Murud','Panvel','Pen','Poladpur','Roha','Shrivardhan','Sudhagad','Tala','Uran',
    ],
    'Ratnagiri' => [
        'Chiplun','Dapoli','Guhagar','Khed','Lanja','Mandangad',
        'Rajapur','Ratnagiri','Sangameshwar',
    ],
    'Sangli' => [
        'Atpadi','Jat','Kadegaon','Kavathemahankal','Khanapur','Miraj',
        'Palus','Shirala','Tasgaon','Valva','Walwa',
    ],
    'Satara' => [
        'Jaoli','Karad','Khandala','Khatav','Koregaon','Mahabaleshwar',
        'Man','Patan','Phaltan','Satara','Wai',
    ],
    'Sindhudurg' => [
        'Deogad','Dodamarg','Kankavli','Kudal','Malvan','Sawantwadi','Vaibhavwadi','Vengurla',
    ],
    'Solapur' => [
        'Akkalkot','Barshi','Karmala','Madha','Malshiras','Mangalvedha',
        'Mohol','Pandharpur','Sangole','Solapur North','Solapur South',
    ],
    'Thane' => [
        'Ambarnath','Bhiwandi','Kalyan','Murbad','Shahapur',
        'Thane','Ulhasnagar',
    ],
    'Wardha' => ['Arvi','Ashti','Deoli','Hinganghat','Karanja','Samudrapur','Seloo','Wardha'],
    'Washim' => ['Arni','Karanja','Malegaon','Mangrulpir','Manora','Risod','Washim'],
    'Yavatmal' => [
        'Arni','Babulgaon','Darwha','Digras','Ghatanji','Kalamb',
        'Kelapur','Mahagaon','Maregaon','Ner','Pusad','Ralegaon',
        'Umarkhed','Wani','Yavatmal','Zari Jamani',
    ],
];

// Gujarat talukas
$talukaData['Gujarat'] = [
    'Ahmedabad' => ['Ahmedabad City','Bavla','Detroj-Rampura','Dholka','Dhandhuka','Mandal','Sanand','Viramgam'],
    'Surat'     => ['Bardoli','Choryasi','Kamrej','Mahuva','Mandvi','Mangrol','Olpad','Palsana','Surat City','Umarpada'],
    'Rajkot'    => ['Dhoraji','Gondal','Jasdan','Jetpur','Kotda Sangani','Lodhika','Paddhari','Rajkot','Upleta','Vinchhiya'],
    'Vadodara'  => ['Dabhoi','Karjan','Padra','Savli','Sinor','Vaghodia','Vadodara City'],
    'Gandhinagar' => ['Dahegam','Gandhinagar','Kalol','Mansa'],
];

// Karnataka talukas
$talukaData['Karnataka'] = [
    'Bengaluru Urban' => ['Anekal','Bengaluru East','Bengaluru North','Bengaluru South','Yelahanka'],
    'Mysuru'    => ['H.D. Kote','Hunsur','K.R. Nagar','Mysuru','Nanjangud','Periyapatna','T. Narasipur'],
    'Belagavi'  => ['Athani','Bailhongal','Belagavi','Chikodi','Gokak','Hukkeri','Khanapur','Raibag','Ramdurg','Savadatti'],
    'Vijayapura'=> ['Basavana Bagewadi','Bijapur','Indi','Muddebihal','Sindagi'],
    'Dharwad'   => ['Dharwad','Hubli','Kalghatgi','Navalgund','Kundgol'],
];

// Tamil Nadu talukas
$talukaData['Tamil Nadu'] = [
    'Chennai'    => ['Ambattur','Alandur','Egmore','Fort St. George','Mambalam','Perambur','Sholinganallur','Tondiarpet'],
    'Coimbatore' => ['Annur','Coimbatore North','Coimbatore South','Mettupalayam','Pollachi','Sulur','Valparai'],
    'Madurai'    => ['Kalligudi','Madurai East','Madurai North','Madurai South','Madurai West','Melur','Peraiyur','Thiruppuvanam','Usilampatti','Vadipatti'],
    'Salem'      => ['Attur','Edapadi','Gangavalli','Mettur','Omalur','Salem','Sankagiri','Valapadi','Yercaud'],
    'Thanjavur'  => ['Kumbakonam','Orathanadu','Papanasam','Pattukkottai','Peravurani','Thanjavur','Thiruvaiyaru','Thiruvidaimarudur'],
];

// Punjab talukas (Sub-divisions/Tehsils)
$talukaData['Punjab'] = [
    'Amritsar' => ['Ajnala','Amritsar East','Amritsar North','Amritsar South','Amritsar West','Baba Bakala','Majitha','Tarn Taran'],
    'Ludhiana' => ['Jagraon','Khanna','Ludhiana East','Ludhiana West','Payal','Raikot','Samrala'],
    'Jalandhar'=> ['Jalandhar Central','Jalandhar East','Jalandhar North','Jalandhar West','Nakodar','Phillaur','Shahkot'],
    'Patiala'  => ['Nabha','Patiala','Rajpura','Samana','Sanaur'],
    'Bathinda' => ['Bathinda','Phul','Rampura Phul','Sangat','Talwandi Sabo'],
];

// Rajasthan talukas (Tehsils)
$talukaData['Rajasthan'] = [
    'Jaipur'   => ['Amer','Bassi','Chaksu','Jaipur North','Jaipur South','Kotputli','Phagi','Sambhar','Sanganer','Shahpura','Viratnagar'],
    'Jodhpur'  => ['Bhopalgarh','Bilara','Jodhpur North','Jodhpur South','Luni','Mandore','Osian','Phalodi','Shergarh'],
    'Udaipur'  => ['Girwa','Gogunda','Jhadol','Kherwara','Kotra','Lasadiya','Mavli','Sarada','Vallabhnagar'],
    'Kota'     => ['Digod','Itawa','Kanwas','Kota North','Kota South','Ladpura','Pipalda','Sangod'],
    'Bikaner'  => ['Bikaner','Chhatargarh','Dungargarh','Khajuwala','Kolayat','Loonkaransar','Nokha','Poogal'],
];

// Uttar Pradesh talukas (Tehsils)
$talukaData['Uttar Pradesh'] = [
    'Lucknow'  => ['Lucknow','Malihabad','Mohanlalganj','Bakshi Ka Talab','Sarojininagar'],
    'Agra'     => ['Agra','Bah','Etmadpur','Fatehabad','Fatehpur Sikri','Kheragarh','Kiraoli'],
    'Kanpur Nagar' => ['Bilhaur','Ghatampur','Kanpur','Kalyanpur','Rsikesh'],
    'Varanasi' => ['Varanasi','Pindra','Rajatalab','Sewapuri'],
    'Prayagraj'=> ['Allahabad','Bara','Handia','Karchana','Koraon','Meja','Phulpur','Soraon'],
    'Meerut'   => ['Hapur','Meerut','Mawana','Sardhana','Modinagar'],
    'Ghaziabad'=> ['Ghaziabad','Loni','Modinagar','Muradnagar'],
    'Mathura'  => ['Chhata','Govardhan','Mathura','Mant','Nandgaon','Vrindavan'],
];

// West Bengal talukas (Blocks)
$talukaData['West Bengal'] = [
    'Kolkata'        => ['Kolkata'],
    'North 24 Parganas' => ['Barasat','Barrackpore','Basirhat','Bongaon','Deganga','Gaighata','Habra','Haroa','Hingalganj','Rajarhat','Sandeshkhali'],
    'South 24 Parganas' => ['Baruipur','Bishnupur','Canning','Diamond Harbour','Gosaba','Jaynagar','Kakdwip','Kulpi','Mathurapur','Namkhana','Patharpratima'],
    'Howrah'         => ['Amta','Bagnan','Bally-Jagachha','Domjur','Jagatballavpur','Panchla','Sankrail','Uluberia'],
    'Hooghly'        => ['Arambag','Chandannagar','Goghat','Haripal','Khanakul','Pursurah','Serampore','Singur','Tarakeswar'],
    'Paschim Medinipur' => ['Belda','Dantan','Debra','Ghatal','Keshpur','Medinipur','Narayangarh','Pingla','Sabang','Salbani'],
];

// Bihar talukas (Blocks)
$talukaData['Bihar'] = [
    'Patna'      => ['Athmalgola','Bakhtiyarpur','Barh','Bihta','Danapur','Dulhin Bazar','Fatwah','Ghoswari','Khusrupur','Maner','Masaurhi','Naubatpur','Paliganj','Patna Sahib','Phulwari','Sampatchak'],
    'Muzaffarpur'=> ['Aurai','Bochahan','Gaighat','Kanti','Kurhani','Maniyari','Motipur','Mushari','Paroo','Sahebganj','Saraiya','Minapur','Muraul'],
    'Gaya'       => ['Amas','Atri','Barachatti','Belaganj','Bodh Gaya','Dobhi','Gurua','Gaya','Imamganj','Khizarsarai','Konch','Manpur','Mohanpur','Paraiya','Sherghati','Tekari','Wazirganj'],
    'Bhagalpur'  => ['Bihpur','Bhagalpur','Gopalpur','Jagdishpur','Kahalgaon','Kharik','Naugachhia','Nathpur','Sanhaula','Shahkund','Sultanganj'],
];

// Madhya Pradesh talukas (Tehsils)
$talukaData['Madhya Pradesh'] = [
    'Bhopal'   => ['Bhopal','Berasia','Huzur','Phanda'],
    'Indore'   => ['Depalpur','Indore','Mhow','Sanwer'],
    'Jabalpur' => ['Jabalpur','Kundam','Patan','Panagar','Shahpura','Sihora'],
    'Gwalior'  => ['Bhitarwar','Dabra','Gwalior','Morar','Pichhore'],
    'Ujjain'   => ['Badnagar','Ghattia','Khachrod','Mahidpur','Nagda','Tarana','Ujjain'],
    'Sagar'    => ['Banda','Bina','Deori','Kesli','Khurai','Rahatgarh','Rehli','Sagar'],
    'Rewa'     => ['Gangeo','Gurh','Hanumana','Huzur','Mauganj','Rewa','Sirmour','Teonthar','Tyonthar'],
];

// Chhattisgarh talukas (Tehsils)
$talukaData['Chhattisgarh'] = [
    'Raipur'   => ['Arang','Abhanpur','Baloda Bazar','Dharsiwa','Raipur'],
    'Durg'     => ['Bhilai','Durg','Patan'],
    'Bilaspur' => ['Bilaspur','Kotba','Mungeli','Takhatpur'],
    'Korba'    => ['Katghora','Korba','Pali','Kartala'],
];

// Jharkhand talukas (Blocks)
$talukaData['Jharkhand'] = [
    'Ranchi'     => ['Angara','Bero','Bundu','Chanho','Kanke','Lapung','Mandar','Namkum','Ormanjhi','Ratu','Silli','Sonahatu','Tamar'],
    'Dhanbad'    => ['Baghmara','Baliapur','Dhanbad','Jharia','Nirsa','Topchanchi'],
    'Bokaro'     => ['Bokaro','Chas','Chandankiyari','Gomia','Jaridih','Kasmar','Nawadih','Peterbar'],
    'East Singhbhum' => ['Baharagora','Boram','Chaibasa','Dhalbhumgarh','Ghatsila','Jamshedpur','Patamda'],
];

// Odisha talukas (Blocks)
$talukaData['Odisha'] = [
    'Khordha' => ['Balianta','Balipatna','Bhubaneswar','Bolagarh','Chilika','Jatni','Khordha','Kujang','Tangi-Chhatia'],
    'Cuttack' => ['Athagarh','Athamallik','Banki','Baramba','Balikuda','Cuttack','Dampara','Kantapada','Mahanga','Narsinghpur','Niali','Nischintakoili','Salepur','Tigiria'],
    'Ganjam'  => ['Asika','Bhanjanagar','Berhampur','Buguda','Chhatrapur','Chikiti','Digapahandi','Hinjili','Jagannathprasad','Kabisuryanagar','Khalikote','Kodala','Kukudakhandi','Patrapur','Polasara','Purusottampur','Sanakhemundi','Sorada'],
    'Puri'    => ['Astaranga','Brahmagiri','Delanga','Gop','Kakatpur','Kanas','Konark','Krushnaprasad','Nimapara','Puri','Satyabadi'],
];

// Insert talukas
$stmtTaluka = $db->prepare("INSERT INTO talukas (district_id, name) VALUES (?, ?)");
$talukaCount = 0;
foreach ($talukaData as $stateName => $stateDistricts) {
    foreach ($stateDistricts as $districtName => $talukas) {
        $districtId = $districtIds[$stateName][$districtName] ?? null;
        if (!$districtId) {
            // Try partial match
            foreach ($districtIds[$stateName] ?? [] as $key => $did) {
                if (stripos($key, $districtName) !== false || stripos($districtName, $key) !== false) {
                    $districtId = $did;
                    break;
                }
            }
        }
        if (!$districtId) {
            echo "  WARNING: District not found: $districtName in $stateName\n";
            continue;
        }
        foreach ($talukas as $taluka) {
            $stmtTaluka->execute([$districtId, $taluka]);
            $talukaCount++;
        }
    }
}
echo "✓ {$talukaCount} Talukas inserted\n";

echo "\n✅ India Location Seeder completed successfully!\n";
echo "   1 country | " . count($states) . " states | {$districtCount} districts | {$talukaCount} talukas\n";
