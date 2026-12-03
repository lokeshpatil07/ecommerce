<?php

namespace App\Support;

class PincodeHelper
{
    /**
     * Map of 3-digit Indian postal code prefixes to City and State.
     */
    protected static array $threeDigitMap = [
        // Maharashtra
        '400' => ['city' => 'Mumbai', 'state' => 'Maharashtra'],
        '401' => ['city' => 'Thane / Palghar', 'state' => 'Maharashtra'],
        '402' => ['city' => 'Raigad', 'state' => 'Maharashtra'],
        '403' => ['city' => 'Panaji', 'state' => 'Goa'],
        '410' => ['city' => 'Pune Rural / Lonavala', 'state' => 'Maharashtra'],
        '411' => ['city' => 'Pune', 'state' => 'Maharashtra'],
        '412' => ['city' => 'Pune District', 'state' => 'Maharashtra'],
        '413' => ['city' => 'Solapur', 'state' => 'Maharashtra'],
        '414' => ['city' => 'Ahmednagar', 'state' => 'Maharashtra'],
        '415' => ['city' => 'Satara / Ratnagiri', 'state' => 'Maharashtra'],
        '416' => ['city' => 'Kolhapur / Sangli', 'state' => 'Maharashtra'],
        '421' => ['city' => 'Kalyan / Dombivli', 'state' => 'Maharashtra'],
        '422' => ['city' => 'Nashik', 'state' => 'Maharashtra'],
        '423' => ['city' => 'Malegaon', 'state' => 'Maharashtra'],
        '424' => ['city' => 'Dhule', 'state' => 'Maharashtra'],
        '425' => ['city' => 'Jalgaon', 'state' => 'Maharashtra'],
        '431' => ['city' => 'Chhatrapati Sambhajinagar', 'state' => 'Maharashtra'],
        '440' => ['city' => 'Nagpur', 'state' => 'Maharashtra'],
        '441' => ['city' => 'Nagpur Rural', 'state' => 'Maharashtra'],
        '442' => ['city' => 'Wardha / Chandrapur', 'state' => 'Maharashtra'],
        '443' => ['city' => 'Buldhana', 'state' => 'Maharashtra'],
        '444' => ['city' => 'Akola / Amravati', 'state' => 'Maharashtra'],
        '445' => ['city' => 'Yavatmal', 'state' => 'Maharashtra'],

        // Delhi & NCR
        '110' => ['city' => 'New Delhi', 'state' => 'Delhi'],
        '121' => ['city' => 'Faridabad', 'state' => 'Haryana'],
        '122' => ['city' => 'Gurugram', 'state' => 'Haryana'],
        '124' => ['city' => 'Rohtak', 'state' => 'Haryana'],
        '131' => ['city' => 'Sonipat', 'state' => 'Haryana'],
        '132' => ['city' => 'Karnal', 'state' => 'Haryana'],
        '133' => ['city' => 'Ambala', 'state' => 'Haryana'],
        '134' => ['city' => 'Panchkula', 'state' => 'Haryana'],

        // Punjab & Chandigarh
        '140' => ['city' => 'Mohali', 'state' => 'Punjab'],
        '141' => ['city' => 'Ludhiana', 'state' => 'Punjab'],
        '143' => ['city' => 'Amritsar', 'state' => 'Punjab'],
        '144' => ['city' => 'Jalandhar', 'state' => 'Punjab'],
        '147' => ['city' => 'Patiala', 'state' => 'Punjab'],
        '160' => ['city' => 'Chandigarh', 'state' => 'Chandigarh'],

        // Himachal Pradesh & J&K
        '171' => ['city' => 'Shimla', 'state' => 'Himachal Pradesh'],
        '173' => ['city' => 'Solan', 'state' => 'Himachal Pradesh'],
        '180' => ['city' => 'Jammu', 'state' => 'Jammu & Kashmir'],
        '190' => ['city' => 'Srinagar', 'state' => 'Jammu & Kashmir'],

        // Uttar Pradesh & Uttarakhand
        '201' => ['city' => 'Noida / Ghaziabad', 'state' => 'Uttar Pradesh'],
        '202' => ['city' => 'Aligarh', 'state' => 'Uttar Pradesh'],
        '208' => ['city' => 'Kanpur', 'state' => 'Uttar Pradesh'],
        '211' => ['city' => 'Prayagraj', 'state' => 'Uttar Pradesh'],
        '221' => ['city' => 'Varanasi', 'state' => 'Uttar Pradesh'],
        '226' => ['city' => 'Lucknow', 'state' => 'Uttar Pradesh'],
        '243' => ['city' => 'Bareilly', 'state' => 'Uttar Pradesh'],
        '244' => ['city' => 'Moradabad', 'state' => 'Uttar Pradesh'],
        '247' => ['city' => 'Saharanpur', 'state' => 'Uttar Pradesh'],
        '248' => ['city' => 'Dehradun', 'state' => 'Uttarakhand'],
        '249' => ['city' => 'Haridwar / Rishikesh', 'state' => 'Uttarakhand'],
        '250' => ['city' => 'Meerut', 'state' => 'Uttar Pradesh'],
        '273' => ['city' => 'Gorakhpur', 'state' => 'Uttar Pradesh'],
        '281' => ['city' => 'Mathura', 'state' => 'Uttar Pradesh'],
        '282' => ['city' => 'Agra', 'state' => 'Uttar Pradesh'],
        '284' => ['city' => 'Jhansi', 'state' => 'Uttar Pradesh'],

        // Rajasthan
        '301' => ['city' => 'Alwar', 'state' => 'Rajasthan'],
        '302' => ['city' => 'Jaipur', 'state' => 'Rajasthan'],
        '305' => ['city' => 'Ajmer', 'state' => 'Rajasthan'],
        '311' => ['city' => 'Bhilwara', 'state' => 'Rajasthan'],
        '313' => ['city' => 'Udaipur', 'state' => 'Rajasthan'],
        '324' => ['city' => 'Kota', 'state' => 'Rajasthan'],
        '334' => ['city' => 'Bikaner', 'state' => 'Rajasthan'],
        '342' => ['city' => 'Jodhpur', 'state' => 'Rajasthan'],

        // Gujarat
        '360' => ['city' => 'Rajkot', 'state' => 'Gujarat'],
        '361' => ['city' => 'Jamnagar', 'state' => 'Gujarat'],
        '364' => ['city' => 'Bhavnagar', 'state' => 'Gujarat'],
        '370' => ['city' => 'Gandhidham / Kutch', 'state' => 'Gujarat'],
        '380' => ['city' => 'Ahmedabad', 'state' => 'Gujarat'],
        '382' => ['city' => 'Gandhinagar', 'state' => 'Gujarat'],
        '388' => ['city' => 'Anand', 'state' => 'Gujarat'],
        '390' => ['city' => 'Vadodara', 'state' => 'Gujarat'],
        '392' => ['city' => 'Bharuch', 'state' => 'Gujarat'],
        '395' => ['city' => 'Surat', 'state' => 'Gujarat'],
        '396' => ['city' => 'Vapi / Valsad', 'state' => 'Gujarat'],

        // Madhya Pradesh & Chhattisgarh
        '452' => ['city' => 'Indore', 'state' => 'Madhya Pradesh'],
        '456' => ['city' => 'Ujjain', 'state' => 'Madhya Pradesh'],
        '462' => ['city' => 'Bhopal', 'state' => 'Madhya Pradesh'],
        '474' => ['city' => 'Gwalior', 'state' => 'Madhya Pradesh'],
        '482' => ['city' => 'Jabalpur', 'state' => 'Madhya Pradesh'],
        '490' => ['city' => 'Bhilai / Durg', 'state' => 'Chhattisgarh'],
        '492' => ['city' => 'Raipur', 'state' => 'Chhattisgarh'],
        '495' => ['city' => 'Bilaspur', 'state' => 'Chhattisgarh'],

        // Telangana & Andhra Pradesh
        '500' => ['city' => 'Hyderabad', 'state' => 'Telangana'],
        '505' => ['city' => 'Karimnagar', 'state' => 'Telangana'],
        '506' => ['city' => 'Warangal', 'state' => 'Telangana'],
        '517' => ['city' => 'Tirupati', 'state' => 'Andhra Pradesh'],
        '520' => ['city' => 'Vijayawada', 'state' => 'Andhra Pradesh'],
        '522' => ['city' => 'Guntur', 'state' => 'Andhra Pradesh'],
        '530' => ['city' => 'Visakhapatnam', 'state' => 'Andhra Pradesh'],
        '533' => ['city' => 'Kakinada / Rajahmundry', 'state' => 'Andhra Pradesh'],

        // Karnataka
        '560' => ['city' => 'Bengaluru', 'state' => 'Karnataka'],
        '570' => ['city' => 'Mysuru', 'state' => 'Karnataka'],
        '575' => ['city' => 'Mangaluru', 'state' => 'Karnataka'],
        '576' => ['city' => 'Udupi', 'state' => 'Karnataka'],
        '580' => ['city' => 'Hubballi-Dharwad', 'state' => 'Karnataka'],
        '590' => ['city' => 'Belagavi', 'state' => 'Karnataka'],

        // Tamil Nadu & Kerala
        '600' => ['city' => 'Chennai', 'state' => 'Tamil Nadu'],
        '605' => ['city' => 'Puducherry', 'state' => 'Puducherry'],
        '620' => ['city' => 'Tiruchirappalli', 'state' => 'Tamil Nadu'],
        '625' => ['city' => 'Madurai', 'state' => 'Tamil Nadu'],
        '627' => ['city' => 'Tirunelveli', 'state' => 'Tamil Nadu'],
        '636' => ['city' => 'Salem', 'state' => 'Tamil Nadu'],
        '638' => ['city' => 'Erode', 'state' => 'Tamil Nadu'],
        '641' => ['city' => 'Coimbatore', 'state' => 'Tamil Nadu'],
        '673' => ['city' => 'Kozhikode', 'state' => 'Kerala'],
        '680' => ['city' => 'Thrissur', 'state' => 'Kerala'],
        '682' => ['city' => 'Kochi', 'state' => 'Kerala'],
        '695' => ['city' => 'Thiruvananthapuram', 'state' => 'Kerala'],

        // West Bengal & East / North East
        '700' => ['city' => 'Kolkata', 'state' => 'West Bengal'],
        '711' => ['city' => 'Howrah', 'state' => 'West Bengal'],
        '713' => ['city' => 'Durgapur / Asansol', 'state' => 'West Bengal'],
        '734' => ['city' => 'Siliguri', 'state' => 'West Bengal'],
        '751' => ['city' => 'Bhubaneswar', 'state' => 'Odisha'],
        '753' => ['city' => 'Cuttack', 'state' => 'Odisha'],
        '769' => ['city' => 'Rourkela', 'state' => 'Odisha'],
        '781' => ['city' => 'Guwahati', 'state' => 'Assam'],
        '800' => ['city' => 'Patna', 'state' => 'Bihar'],
        '826' => ['city' => 'Dhanbad', 'state' => 'Jharkhand'],
        '831' => ['city' => 'Jamshedpur', 'state' => 'Jharkhand'],
        '834' => ['city' => 'Ranchi', 'state' => 'Jharkhand'],
    ];

    /**
     * Map of 2-digit Indian postal code prefixes to State.
     */
    protected static array $twoDigitStateMap = [
        '11' => ['city' => 'New Delhi', 'state' => 'Delhi'],
        '12' => ['city' => 'Haryana', 'state' => 'Haryana'],
        '13' => ['city' => 'Haryana', 'state' => 'Haryana'],
        '14' => ['city' => 'Punjab', 'state' => 'Punjab'],
        '15' => ['city' => 'Punjab', 'state' => 'Punjab'],
        '16' => ['city' => 'Chandigarh', 'state' => 'Chandigarh'],
        '17' => ['city' => 'Himachal Pradesh', 'state' => 'Himachal Pradesh'],
        '18' => ['city' => 'Jammu', 'state' => 'Jammu & Kashmir'],
        '19' => ['city' => 'Srinagar', 'state' => 'Jammu & Kashmir'],
        '20' => ['city' => 'Western UP', 'state' => 'Uttar Pradesh'],
        '21' => ['city' => 'Southern UP', 'state' => 'Uttar Pradesh'],
        '22' => ['city' => 'Central UP', 'state' => 'Uttar Pradesh'],
        '23' => ['city' => 'Eastern UP', 'state' => 'Uttar Pradesh'],
        '24' => ['city' => 'Rohilkhand', 'state' => 'Uttar Pradesh'],
        '25' => ['city' => 'Western UP', 'state' => 'Uttar Pradesh'],
        '26' => ['city' => 'Kumaon', 'state' => 'Uttarakhand'],
        '27' => ['city' => 'Gorakhpur / Eastern UP', 'state' => 'Uttar Pradesh'],
        '28' => ['city' => 'Bundelkhand', 'state' => 'Uttar Pradesh'],
        '30' => ['city' => 'Jaipur / Central RJ', 'state' => 'Rajasthan'],
        '31' => ['city' => 'Mewar', 'state' => 'Rajasthan'],
        '32' => ['city' => 'Kota / Hadoti', 'state' => 'Rajasthan'],
        '33' => ['city' => 'Bikaner / Shekhawati', 'state' => 'Rajasthan'],
        '34' => ['city' => 'Marwar / Jodhpur', 'state' => 'Rajasthan'],
        '36' => ['city' => 'Saurashtra', 'state' => 'Gujarat'],
        '37' => ['city' => 'Kutch', 'state' => 'Gujarat'],
        '38' => ['city' => 'Ahmedabad / North Gujarat', 'state' => 'Gujarat'],
        '39' => ['city' => 'Surat / South Gujarat', 'state' => 'Gujarat'],
        '40' => ['city' => 'Mumbai / Konkan', 'state' => 'Maharashtra'],
        '41' => ['city' => 'Pune / Western Maharashtra', 'state' => 'Maharashtra'],
        '42' => ['city' => 'North Maharashtra', 'state' => 'Maharashtra'],
        '43' => ['city' => 'Marathwada', 'state' => 'Maharashtra'],
        '44' => ['city' => 'Vidarbha', 'state' => 'Maharashtra'],
        '45' => ['city' => 'Malwa / Indore', 'state' => 'Madhya Pradesh'],
        '46' => ['city' => 'Bhopal Region', 'state' => 'Madhya Pradesh'],
        '47' => ['city' => 'Gwalior / Chambal', 'state' => 'Madhya Pradesh'],
        '48' => ['city' => 'Mahakoshal / Jabalpur', 'state' => 'Madhya Pradesh'],
        '49' => ['city' => 'Chhattisgarh', 'state' => 'Chhattisgarh'],
        '50' => ['city' => 'Telangana', 'state' => 'Telangana'],
        '51' => ['city' => 'Rayalaseema', 'state' => 'Andhra Pradesh'],
        '52' => ['city' => 'Coastal Andhra', 'state' => 'Andhra Pradesh'],
        '53' => ['city' => 'North Coastal Andhra', 'state' => 'Andhra Pradesh'],
        '56' => ['city' => 'Bengaluru Urban/Rural', 'state' => 'Karnataka'],
        '57' => ['city' => 'Old Mysore / Coastal Karnataka', 'state' => 'Karnataka'],
        '58' => ['city' => 'North Karnataka', 'state' => 'Karnataka'],
        '59' => ['city' => 'Kittur Karnataka', 'state' => 'Karnataka'],
        '60' => ['city' => 'Chennai Region', 'state' => 'Tamil Nadu'],
        '61' => ['city' => 'Cauvery Delta', 'state' => 'Tamil Nadu'],
        '62' => ['city' => 'South Tamil Nadu', 'state' => 'Tamil Nadu'],
        '63' => ['city' => 'Kongu Nadu', 'state' => 'Tamil Nadu'],
        '64' => ['city' => 'Coimbatore Region', 'state' => 'Tamil Nadu'],
        '67' => ['city' => 'North Malabar', 'state' => 'Kerala'],
        '68' => ['city' => 'Central Kerala', 'state' => 'Kerala'],
        '69' => ['city' => 'South Kerala', 'state' => 'Kerala'],
        '70' => ['city' => 'Kolkata Metropolitan', 'state' => 'West Bengal'],
        '71' => ['city' => 'Howrah / Hooghly', 'state' => 'West Bengal'],
        '72' => ['city' => 'South West Bengal', 'state' => 'West Bengal'],
        '73' => ['city' => 'North Bengal', 'state' => 'West Bengal'],
        '74' => ['city' => 'South 24 Parganas', 'state' => 'West Bengal'],
        '75' => ['city' => 'Odisha Coastal', 'state' => 'Odisha'],
        '76' => ['city' => 'Southern Odisha', 'state' => 'Odisha'],
        '77' => ['city' => 'Western Odisha', 'state' => 'Odisha'],
        '78' => ['city' => 'Assam', 'state' => 'Assam'],
        '79' => ['city' => 'North East', 'state' => 'Assam & North East'],
        '80' => ['city' => 'Patna / Central Bihar', 'state' => 'Bihar'],
        '81' => ['city' => 'South Bihar', 'state' => 'Bihar'],
        '82' => ['city' => 'North Jharkhand', 'state' => 'Jharkhand'],
        '83' => ['city' => 'Ranchi / South Jharkhand', 'state' => 'Jharkhand'],
        '84' => ['city' => 'North Bihar', 'state' => 'Bihar'],
        '85' => ['city' => 'East Bihar', 'state' => 'Bihar'],
    ];

    /**
     * Resolve accurate Indian City and State from a 6-digit PIN code.
     *
     * @param string $pincode
     * @return array{city: string, state: string}
     */
    public static function lookup(string $pincode): array
    {
        $clean = preg_replace('/\D/', '', $pincode);

        if (strlen($clean) !== 6) {
            return ['city' => 'India', 'state' => 'India'];
        }

        $prefix3 = substr($clean, 0, 3);
        if (isset(self::$threeDigitMap[$prefix3])) {
            return self::$threeDigitMap[$prefix3];
        }

        $prefix2 = substr($clean, 0, 2);
        if (isset(self::$twoDigitStateMap[$prefix2])) {
            return self::$twoDigitStateMap[$prefix2];
        }

        return ['city' => 'India', 'state' => 'India'];
    }
}
