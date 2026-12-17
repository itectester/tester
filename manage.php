<?php 
error_reporting(0);
header('Content-Type: application/json');
class Devjo
{ 
public $headers = array('Origin: https://www.icloud.com ', 'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36 ', 'Content-Type: text/plain ', 'Accept: */*', 'Referer: https://www.icloud.com/ ', 'Accept-Encoding: gzip, deflate ', 'Accept-Language: en-US,en;q=0.8 ');
    private $XAppletoken;
    private $XAppletokenR;
    private $authToken;
    private $username;
    private $password;
    private $server;
    private $devices_list = array();
public function iLogin($username, $password,$XAppletoken){
        $this->username = $username;
        $this->password = $password;
        $this->XAppletoken = $XAppletoken;
        $url = "https://setup.icloud.com/setup/ws/1/accountLogin";
      $data = array(
		//	'apple_id' => $this->username,
		//	'password' => $this->password,
		//	'extended_login' => 'rememberMe',
			'dsWebAuthToken' => $this->XAppletoken,
		//	'appName' => 'find',
        'accountCountryCode' => 'US'
		);
        $response            = $this->Posti($url, $data);
        $result              = $response[0];
       $result_with_headers = $response[1];
        $first = json_decode($result, true);
        if (isset($first["error"])) {
        return false;
        } 
        else {
if (isset($first["domainToUse"])) {
        $this->headers = array('Origin: https://www.icloud.com.cn',
        'User-Agent: User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36 ',
        'Content-Type: text/plain ',
        'Accept: */*',
        'Referer: https://www.icloud.com.cn/ ',
        'Sec-Fetch-Site: same-site ',
        'Accept-Encoding: gzip, deflate ',
        'Connection: keep-alive ',
        'Accept-Language: en-US,en;q=0.8 ');
        $url = "https://setup.icloud.com/setup/ws/1/accountLogin";
        $data = array(
		//	'apple_id' => $this->username,
		//	'password' => $this->password,
		//	'extended_login' => 'rememberMe',
			'dsWebAuthToken' => $this->XAppletoken,
		//	'appName' => 'find',
        'accountCountryCode' => 'US'
		);
        $response = $this->Posti($url, $data);
        $result              = $response[0];
        $result_with_headers = $response[1];
        $first = json_decode($result, true);
        }
            $this->serverA =  $first["webservices"]["account"]["url"];
            $this->server = $first["webservices"]["findme"]["url"];
            preg_match_all('/^Set-Cookie:\s*([^;]*)/mi', $result_with_headers, $matches);
            $cookies = "";
            foreach ($matches[0] as $value) {
                $value = str_replace("Set-Cookie: ", "", $value);
                $cookies .= $value . "; ";
            }
            $this->headers[6] = "Cookie: " . $cookies;
            return true;
        }
    }
public function iGetAuthToken($devicesid,$serverContext) {
                // $url  = $this->server."/fmipservice/client/web/authForUserDevice";
               $url  =  $this->serverA."/setup/ws/1/fmipWebAuthenticate";
                $body = json_encode(array(
                    "serverContext"=>"' . $serverContext . '",
                    'device' => $devicesid, 
                	'apple_id' => $this->username,
		        	'dsWebAuthToken' => $this->XAppletoken,
                    'authToken' => $this->password,
                    'generateFmipWebShortLivedToken' => true,
                    ));
                list($headers, $body) = $this->Post($url, $body);
                $resultaukens = json_decode($headers,true) ;
               // echo json_encode ($resultaukens);
             $mmeFmipWebShortLivedToken = $resultaukens['tokens']['mmeFmipWebShortLivedToken'];
             return $mmeFmipWebShortLivedToken;
    }
public function iGetDetails($pass) {
      $this->password = $pass;
        $url = $this->server."/fmipservice/client/web/initClient";
        $response = $this->initClient($url, "");
        $result        = json_decode($response[0]);
        $devices       = $result->content;
        $userinfos      = $result->userInfo;
        $user           = $userinfos->firstName." ".$userinfos->lastName;
        $serverContext = json_encode($result->serverContext);
        $a = "";
        $i = 0;
        foreach($devices as $device){
            $i++;
            $devicesid=$device->id;
            $devicesline=$device->deviceStatus;
            $lostDevice = $device->lostDevice;
            $messagagetext = $lostDevice->text;
            $messagagenumber = $lostDevice->ownerNbr; 
            $name = $device->name;
            $modelDisplayName = $device->deviceDisplayName;
     if ($devicesline != 200) {
    $devicestate="OFFLINE";
    $removerme = $this->itechnooremove($devicesid,$serverContext);
    $remover= "REMOVED --- OK\n";
            }
    else {
    $devicestate="Online!";
    $remover = "Try Disconnect! --- OK\n";
       $removerme = $this->itechnooremove($devicesid,$serverContext);
            }
            $a.="[$i] $name - $modelDisplayName -> $devicestate $messagagetext $messagagenumber\n Autoremovetest: $removerme \n Autoremove: $remover\n===============\n";
        }
        echo "$user has $i devices:\n";
        echo $a;
    }
public function initClient($url, $data){
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        //curl_setopt($ch, CURLOPT_PROXY, '127.0.0.1:8080');
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $this->headers);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_ENCODING, 'UTF-8');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        $result = curl_exec($ch);
        curl_setopt($ch, CURLOPT_HEADER, true);
        $result_with_headers = curl_exec($ch);
        return array(
            $result,
            $result_with_headers
        );
        }
public function Post($url, $data){
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        //curl_setopt($ch, CURLOPT_PROXY, '127.0.0.1:8080');
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $this->headers);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
       // curl_setopt($ch, CURLOPT_ENCODING, 'UTF-8');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        $result = curl_exec($ch);
        curl_setopt($ch, CURLOPT_HEADER, true);
        $result_with_headers = curl_exec($ch);
        return array(
            $result,
            $result_with_headers
        );
}
public function Posti($url, $data){
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        //curl_setopt($ch, CURLOPT_PROXY, '127.0.0.1:8080');
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $this->headers);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_ENCODING, 'UTF-8');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        $result = curl_exec($ch);
        curl_setopt($ch, CURLOPT_HEADER, true);
        $result_with_headers = curl_exec($ch);
        return array(
            $result,
            $result_with_headers
        );
    }
public function itechnooremove($devicesid,$serverContext){
                $mmeFmipWebShortLivedToken = $this->iGetAuthToken($devicesid,$serverContext);
               $url      = $this->server . "/fmipservice/client/web/remove";
                $response = $this->postRemove($url,$devicesid, $mmeFmipWebShortLivedToken,$serverContext);
      // echo  $response[1] ;
    }
public function postRemove($server,$id, $tokeacess,$serverContext) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $server);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $this->headers);
        $data = "{\"device\":\"" . $id . "\",\"webTokenV2\": true,\"authToken\":\"".$tokeacess."\",\"serverContext\":" . $serverContext . ",\"clientContext\":{\"appName\":\"iCloud Find (Web)\",\"appVersion\":\"2.0\",\"timezone\":\"US/Pacific\",\"inactiveTime\":97,\"apiVersion\":\"3.0\",\"fmly\":true}}";
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_HEADER, true);
        $response = curl_exec($ch);
        $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $header = substr($response, 0, $header_size);
        $body = substr($response, $header_size);
       //   "Headers:\n" . $header;
       //   "\nBody:\n" . $body;
        curl_close($ch);
        return array($body,$header);
    }
}


// 1. Get data from POST (Secure)
$emaili      = $_POST['email'] ?? '';
$Apptoken64  = $_POST['apptoken_b64'] ?? '';
$passi       = $_POST['password_b64'] ?? '';
// 2. Decode the Base64 data
$passii      = base64_decode($passi);
$Apptoken    = base64_decode($Apptoken64);
// 3. Verify they are not empty before proceeding
if (!empty($emaili) && !empty($passii) && !empty($Apptoken)) {
// Run your Admin class here...
$FMI = new Devjo();
$remove=$FMI->iLogin($emaili,$passii,$Apptoken);
if($remove == true)
{
$removeResults = $FMI->iGetDetails($passii);
echo $removeResults; 
    } 
	else
{echo "Invalid data";
}
} 
else {
echo "false";
}
exit;
?>