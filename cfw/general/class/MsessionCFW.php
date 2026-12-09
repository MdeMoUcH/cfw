<?php
/*
 * Sessiones La Gran M
 * La Gran M | 2010-10-02
 * lagranm.com
 */

class MsessionCFW extends AppConf
{
	public $data;
	private static $ruta_cookie = null;
	
    function __construct()
    {
		parent::__construct();
		
        if(session_status() !== PHP_SESSION_ACTIVE)
        {
            $s_ruta = $this->rutaCookie();
            ini_set("session.use_strict_mode", "1");
            //En una subcarpeta, nombre propio: no choca con la cookie de otro sitio del dominio.
            if($s_ruta !== "/" && ini_get("session.name") === "PHPSESSID")
            {
                session_name("CFW".substr(hash("sha256", $s_ruta), 0, 16));
            }//if
            session_set_cookie_params(array(
                "lifetime" => 0,
                "path" => $s_ruta,
                "secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
                "httponly" => true,
                "samesite" => "Lax"
            ));
            session_start();
        }//if
        
        //Solo vale una sesión creada por este sitio.
        if(!isset($_SESSION[$this->config["name"]]) || !isset($_SESSION["cfw_sitio"]) || !is_string($_SESSION["cfw_sitio"]) || !hash_equals($this->idSitio(), $_SESSION["cfw_sitio"]))
        {
            //Si es de otro sitio, id nuevo sin tocar su archivo.
            if(!empty($_SESSION))
            {
                session_regenerate_id(false);
            }//if
            $this->iniciarDatos();
            //Aquí y no en iniciarDatos: un iniciarDatos propio sin parent:: no la pierde.
            $this->data["cfw_sitio"] = $this->idSitio();
        }//if
        else
        {
			$this->data = $_SESSION;
			
            $this->data["session_id"] = session_id();
            $this->data["last_time"] = date("Y-m-d H:i:s");
        }//else
        
        if(empty($this->data["csrf"]))
        {
            $this->nuevoCsrf();
        }//if

        $this->actualiza();
    }//fun
    
    
    function iniciarDatos()
    {
        $this->data = array();
        $this->data[$this->config["name"]] = ":)";
        $this->data["time"] = date("Y-m-d H:i:s");
        $this->data["last_time"] = date("Y-m-d H:i:s");
        $this->data["logueado"] = "";
        $this->data["id_usuario"] = "";
        $this->data["admin"] = false;
        $this->data["ip"] = get_ip();
        $this->data["lang"] = $this->config["lang_default"];

        $this->data["paginas"] = 1;
    }//fun


    //Ruta de urlbase para las cookies del sitio; "/" si no hay una válida.
    function rutaCookie()
    {
        //Se calcula una vez por petición: el aviso del log no se repite.
        if(self::$ruta_cookie !== null)
        {
            return self::$ruta_cookie;
        }//if

        $s_url = is_string($this->config["urlbase"]) ? $this->config["urlbase"] : "";
        $s_ruta = parse_url($s_url, PHP_URL_PATH);
        if(!is_string($s_ruta) || substr($s_ruta, 0, 1) !== "/" || preg_match('/[\x00-\x20\x7f;,]/', $s_ruta))
        {
            if($s_url !== "")
            {
                error_log("CFW: urlbase no tiene una ruta válida para las cookies; se usa /");
            }//if
            $s_ruta = "/";
        }//if

        self::$ruta_cookie = $s_ruta;
        return $s_ruta;
    }//fun


    private function idSitio()
    {
        return hash("sha256", is_string($this->config["urlbase"]) ? $this->config["urlbase"] : "");
    }//fun


    function actualiza()
    {
        $_SESSION = $this->data;
    }//fun
    
    
    function nuevoCsrf()
    {
        $this->data["csrf"] = bin2hex(random_bytes(32));
    }//fun
    
    
    function comprobarCsrf($s_token)
    {
        //Como comprobar_csrf de index.php: un token de sesión vacío o que no sea cadena nunca vale.
        $s_sesion = isset($this->data["csrf"]) ? $this->data["csrf"] : null;
        return is_string($s_sesion) && $s_sesion !== "" && is_string($s_token) && hash_equals($s_sesion, $s_token);
    }//fun
    

    //Un nonce por formulario con contraseñas: el texto cifrado no se puede reenviar.
    function nuevoNonce()
    {
        $s_nonce = bin2hex(random_bytes(16));
        $a_nonces = (isset($this->data["nonces"]) && is_array($this->data["nonces"])) ? $this->data["nonces"] : array();
        $a_nonces[$s_nonce] = time();
        
        $this->data["nonces"] = array_slice($a_nonces, -20, null, true);
        $this->actualiza();
        
        return $s_nonce;
    }//fun
    
    
    //Válido o no, se gasta, y con él los caducados.
    function consumirNonce($s_nonce)
    {
        $a_nonces = (isset($this->data["nonces"]) && is_array($this->data["nonces"])) ? $this->data["nonces"] : array();
        $i_ahora = time();
        
        $b_valido = is_string($s_nonce) && isset($a_nonces[$s_nonce]) && $i_ahora - $a_nonces[$s_nonce] < 1800;
        if(is_string($s_nonce))
        {
            unset($a_nonces[$s_nonce]);
        }//if
        
        foreach($a_nonces as $s_clave=>$i_tiempo)
        {
            if($i_ahora - $i_tiempo >= 1800)
            {
                unset($a_nonces[$s_clave]);
            }//if
        }//foreach
        
        $this->data["nonces"] = $a_nonces;
        $this->actualiza();
        
        return $b_valido;
    }//fun
    
    
    function isUserAdmin()
    {
        if($this->data["logueado"] != "" && $this->data["admin"])
        {
            return true;
        }//if

        return false;
    }//fun


    function isUserLogged()
    {
        if($this->data["logueado"] != "")
        {
            return true;
        }//if

        return false;
    }//fun


    function setUserLogged($s_nick_user,$id_user,$tipo_user = 0,$lang = "")
    {
        session_regenerate_id(true);
        
        $this->data["session_id"] = session_id();
        $this->data["logueado"] = $s_nick_user;
        $this->data["id_usuario"] = $id_user;
        if($tipo_user != 1)
        {
            $this->data["admin"] = false;
        }//if
        else
        {
            $this->data["admin"] = true;
        }//else
        
        //GestorIdiomas decide en cada lectura si este idioma sigue activo.
        if(is_string($lang) && preg_match('/^[a-z]{2}$/D', $lang)){
			$this->data["lang"] = $lang;
		}else{
			$this->data["lang"] = $this->config["lang_default"];
		}
		
        $this->nuevoCsrf();
        $this->actualiza();
    }//fun

	//Solo la sesión: quien llama guarda el idioma en la BD.
	function setLang($s_codigo)
	{
		if(is_string($s_codigo) && preg_match('/^[a-z]{2}$/D', $s_codigo))
		{
			$this->data["lang"] = $s_codigo;
		}//if
		else
		{
			$this->data["lang"] = $this->config["lang_default"];
		}//else

		$this->actualiza();
	}//fun

	function setUserOut()
    {
        //session_destroy no sirve: el siguiente session_start reutilizaría el id.
        $_SESSION = array();
        session_regenerate_id(true);
        
        $this->iniciarDatos();
        $this->data["cfw_sitio"] = $this->idSitio();
        $this->nuevoCsrf();
        $this->actualiza();
    }//fun

}//class
