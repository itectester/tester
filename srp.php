<?php
declare(strict_types=1);
// SRP-6a library for Apple GSA auth. Provides: Hash, Mode, PrimeField, Srp, Client + utils.

class Hash { const SHA1=3; const SHA256=5; const SHA384=6; const SHA512=7; }
class Mode { const RFC2945=0; const SRPTools=1; const GoSRP=2; const GSA=3; }

function bit_length($n): int { if($n==0)return 0; $n=(is_string($n))?gmp_init($n):$n; return strlen(gmp_strval($n,2)); }
function byte_length($n): int { return intdiv(bit_length($n)+7,8); }
function bigint_from_bytes(string $buf) { $r=gmp_init(0); for($i=0;$i<strlen($buf);$i++){$r=gmp_mul($r,256);$r=gmp_add($r,ord($buf[$i]));} return $r; }
function bytes_from_bigint($v): string { if(!is_object($v))$v=gmp_init($v); if(gmp_cmp($v,0)==0)return "\x00"; $b=[]; $t=$v; while(gmp_cmp($t,0)>0){$b[]=chr(gmp_intval(gmp_mod($t,256)));$t=gmp_div_q($t,256);} return implode('',array_reverse($b)); }
function to_zn($a,$n){ if(!is_object($a))$a=gmp_init($a); if(!is_object($n))$n=gmp_init($n); if(gmp_cmp($n,1)<0)throw new InvalidArgumentException("n>0"); $r=gmp_mod($a,$n); if(gmp_cmp($r,0)<0)$r=gmp_add($r,$n); return $r; }
function e_gcd($a,$b): array { if(!is_object($a))$a=gmp_init($a); if(!is_object($b))$b=gmp_init($b); if(gmp_cmp($a,1)<0||gmp_cmp($b,1)<0)throw new InvalidArgumentException("a,b>0"); $x=gmp_init(0);$y=gmp_init(1);$u=gmp_init(1);$v=gmp_init(0); while(gmp_cmp($a,0)!=0){$q=gmp_div_q($b,$a);$r=gmp_mod($b,$a);$m=gmp_sub($x,gmp_mul($u,$q));$n=gmp_sub($y,gmp_mul($v,$q));$b=$a;$a=$r;$x=$u;$y=$v;$u=$m;$v=$n;} return ["g"=>$b,"x"=>$x,"y"=>$y]; }
function mod_inv($a,$n){ if(!is_object($a))$a=gmp_init($a); if(!is_object($n))$n=gmp_init($n); $e=e_gcd(to_zn($a,$n),$n); if(gmp_cmp($e["g"],1)!=0)throw new InvalidArgumentException("no inverse"); return to_zn($e["x"],$n); }
function mod_pow($x,$y,$m){ if(!is_object($x))$x=gmp_init($x); if(!is_object($y))$y=gmp_init($y); if(!is_object($m))$m=gmp_init($m); if(gmp_cmp($m,1)<0)throw new InvalidArgumentException("m>0"); elseif(gmp_cmp($m,1)==0)return gmp_init(0); $x=to_zn($x,$m); if(gmp_cmp($y,0)<0)return mod_inv(mod_pow($x,gmp_neg($y),$m),$m); $r=gmp_init(1); while(gmp_cmp($y,0)>0){ if(gmp_cmp(gmp_mod($y,2),1)==0){$r=gmp_mod(gmp_mul($r,$x),$m);} $y=gmp_div_q($y,2); $x=gmp_mod(gmp_mul($x,$x),$m);} return $r; }
function concat_bytes(...$a): string { return implode('',$a); }
function xor_bytes(string $a,string $b): string { if(strlen($a)!=strlen($b))throw new InvalidArgumentException("len"); $r=''; for($i=0;$i<strlen($a);$i++)$r.=chr(ord($a[$i])^ord($b[$i])); return $r; }
function to_hex(string $b): string { return bin2hex($b); }
function from_hex(string $h): string { return hex2bin($h); }
function constant_time_compare(string $a,string $b): bool { if(strlen($a)!=strlen($b))return false; $r=0; for($i=0;$i<strlen($a);$i++)$r|=ord($a[$i])^ord($b[$i]); return $r===0; }
function hash_func(int $h,string $d): string { switch($h){case Hash::SHA1:return hash('sha1',$d,true);case Hash::SHA256:return hash('sha256',$d,true);case Hash::SHA384:return hash('sha384',$d,true);case Hash::SHA512:return hash('sha512',$d,true);} throw new InvalidArgumentException("bad hash"); }
function hash_interleave(int $h,string $data): string { $c=$data; for($i=0;$i<strlen($c);$i++){ if(ord($c[$i])!=0){ if((strlen($c)-$i)%2==1)$i++; $c=substr($c,$i); break; } } $hl=intdiv(strlen($c),2); $e=''; $o=''; for($i=0;$i<$hl;$i++){$e.=$c[$i*2];$o.=$c[$i*2+1];} $h1=hash_func($h,$e); $h2=hash_func($h,$o); $r=''; for($i=0;$i<strlen($h1);$i++)$r.=$h1[$i].$h2[$i]; return $r; }

class PrimeField { public $g; public $N; public $n; public function __construct($g,$N,$n){$this->g=gmp_init($g);$this->N=gmp_init($N);$this->n=$n;} }

$primes_json = '{"2048":{"g":2,"N":"0xac6bdb41324a9a9bf166de5e1389582faf72b6651987ee07fc3192943db56050a37329cbb4a099ed8193e0757767a13dd52312ab4b03310dcd7f48a9da04fd50e8083969edb767b0cf6095179a163ab3661a05fbd5faaae82918a9962f0b93b855f97993ec975eeaa80d740adbf4ff747359d041d5c33ea71d281e446b14773bca97b43a23fb801676bd207a436c6481f1d2b9078717461a5b9d32e688f87748544523b524b0d57d5ea77a2775d2ecfa032cfbdbf52fb3786160279004e57ae6af874e7303ce53299ccc041c7bc308d82a5698f3a8d0c38271ae35f8e9dbfbb694b5c803d89f7ae435de236d525f54759b65e372fcd68ef20fa7111f9e4aff73","n":256}}';
$prime_data = json_decode($primes_json, true);
if ($prime_data === null) throw new Exception("Failed to parse embedded primes JSON");
$KNOWN_PRIME_FIELDS = [];
foreach ($prime_data as $key => $value) {
    $bits = (int)trim((string)$key);
    $KNOWN_PRIME_FIELDS[$bits] = new PrimeField($value['g'] ?? 2, trim((string)($value['N'] ?? '')), (int)($value['n'] ?? 0));
}
function find_prime_field(int $bits = 0): PrimeField { global $KNOWN_PRIME_FIELDS; if($bits==0)$bits=2048; if(!isset($KNOWN_PRIME_FIELDS[$bits]))throw new InvalidArgumentException("bad bits $bits"); return $KNOWN_PRIME_FIELDS[$bits]; }
function pad($x, int $n): string { $b=bytes_from_bigint($x); if(strlen($b)>=$n)return $b; return str_repeat("\x00",$n-strlen($b)).$b; }

class Srp {
    private $m; private $h; private $pf;
    public function __construct(int $m, int $h, int $bits=0){ $this->m=$m; $this->h=$h; $this->pf=find_prime_field($bits); }
    public function get_mode(): int { return $this->m; }
    public function get_hash(): int { return $this->h; }
    public function get_prime_field(): PrimeField { return $this->pf; }
    public function hash_int(string $buf) { return bigint_from_bytes(hash_func($this->h,$buf)); }
    public function new_client(string $I, string $p, $a=null): Client {
        if($a===null)$a=bigint_from_bytes(random_bytes($this->pf->n));
        $i=($this->m==Mode::GoSRP)?hash_func($this->h,$I):$I;
        $p=($this->m==Mode::GoSRP)?hash_func($this->h,$p):$p;
        $k=$this->hash_int(concat_bytes(bytes_from_bigint($this->pf->N),pad($this->pf->g,$this->pf->n)));
        $A=mod_pow($this->pf->g,$a,$this->pf->N);
        return new Client($this,$i,$p,$a,$A,$k);
    }
}
class Client {
    private $s; private $i; private $p; private $a; private $A; private $k; private $_K=''; private $_M='';
    public function __construct(Srp $s,string $i,string $p,$a,$A,$k){ $this->s=$s;$this->i=$i;$this->p=$p;$this->a=$a;$this->A=$A;$this->k=$k; }
    public function get_public_A(){ return $this->A; }
    public function set_p(string $p): void { $this->p=$p; }
    public function generate(string $salt, string $B): string {
        $Bn=bigint_from_bytes($B);
        if(gmp_cmp(gmp_mod($Bn,$this->s->get_prime_field()->N),0)==0)throw new InvalidArgumentException("bad B");
        $u=$this->s->hash_int(concat_bytes(pad($this->A,$this->s->get_prime_field()->n),pad($Bn,$this->s->get_prime_field()->n)));
        if(gmp_cmp($u,0)==0)throw new InvalidArgumentException("bad u");
        $pf=$this->s->get_prime_field();
        $inner=concat_bytes(($this->s->get_mode()==Mode::GSA)?'':$this->i,"\x3A",$this->p);
        $x=$this->s->hash_int(concat_bytes($salt,hash_func($this->s->get_hash(),$inner)));
        $t0=gmp_mul(mod_pow($pf->g,$x,$pf->N),$this->k);
        $t1=gmp_sub($Bn,$t0);
        $t2=gmp_add($this->a,gmp_mul($u,$x));
        $S=mod_pow($t1,$t2,$pf->N);
        $this->_K=hash_func($this->s->get_hash(),bytes_from_bigint($S));
        $this->_M=hash_func($this->s->get_hash(),concat_bytes(xor_bytes(hash_func($this->s->get_hash(),bytes_from_bigint($pf->N)),hash_func($this->s->get_hash(),($this->s->get_mode()==Mode::GSA)?pad($pf->g,$pf->n):bytes_from_bigint($pf->g))),hash_func($this->s->get_hash(),$this->i),$salt,bytes_from_bigint($this->A),bytes_from_bigint($Bn),$this->_K));
        return to_hex($this->_M);
    }
    public function generate_m2(): string { if(empty($this->_M))throw new LogicException("no M"); return hash_func($this->s->get_hash(),concat_bytes(bytes_from_bigint($this->A),$this->_M,$this->_K)); }
}