<?php
/***************
 * 
 * CFW - Framework MVC en PHP
 * MdeMoUcH - mdemouch@gmail.com
 * 2010
 * 
 ***************/




class PageCFW extends App
{
	public $vars;
	//Motivo del último fallo de leerPassCifradas: "clave" (del servidor) o "dato" (caducado, repetido o manipulado).
	protected $s_fallo_cifrado = "";
	//Solo la pone revalidarSesion cuando la BD confirma que es administrador; index.php la exige en AdminHelper y PaginaAdmin.
	private $b_admin_revalidado = false;
	//Solo la pone revalidarSesion cuando la BD confirma el usuario; index.php la exige en PaginaUsuario.
	private $b_usuario_revalidado = false;
	
	function __construct()
	{
		parent::__construct();
		$this->vars  = array();
		$this->vars["charset"] = $this->config["charset"];
		$this->vars["app_name"] = $this->config["name"];
		$this->vars["page_description"] = "";
		$this->vars["page_keywords"] = "";
		$this->vars["css"] = "";
		$this->vars["js"] = "";
		$this->vars["menu"] = "";
		//$this->vars["menu"] = $this->get_menu();
		$this->vars["body"] = "";
		
		//$this->add_include("css",$this->config["urlbase"]."css/cfw/style.css");
		$this->add_include("css",$this->config["urlbase"]."css/cfw/tablas.css?v=3");
	}//fun __construct
	
	
	protected function redirigir($url)
	{
		header("Location: ".$url);
		exit;
	}//fun redirigir
	
	
	//exigirUsuario y exigirAdmin son final: una subclase no puede saltarse la revalidación.
	final protected function exigirUsuario()
	{
		$this->revalidarSesion(false);
	}//fun exigirUsuario
	
	
	final protected function exigirAdmin()
	{
		$this->revalidarSesion(true);
	}//fun exigirAdmin
	
	
	//Comprueba en la BD que el usuario de la sesión sigue activo y, si se pide, que sigue siendo administrador.
	private function revalidarSesion($b_admin)
	{
		$s_destino = $this->config["urlbase"]."admin/login";
		
		//Los exit cortan la petición aunque una subclase redefina redirigir o showError sin terminar.
		if(!$this->session->isUserLogged() || ($b_admin && !$this->session->isUserAdmin()))
		{
			$this->negarSesion($s_destino);
			exit;
		}//if
		
		$orm = new Usuarios();
		$a_usuario = $orm->getActivoById($this->session->data["id_usuario"]);
		$b_error = count($orm->errores) >= 1;
		$orm->cerrar();
		
		if($b_error)
		{
			//Un fallo de la BD no debe cerrar la sesión.
			http_response_code(503);
			$this->showError(t("text_servicio_no_disponible"));
			exit;
		}//if
		
		if(!$a_usuario || ($b_admin && $a_usuario["fk_tipo_usuario"] != 1))
		{
			$this->session->setUserOut();
			$this->negarSesion($s_destino);
			exit;
		}//if
		
		if($a_usuario["fk_idioma"] !== $this->session->data["lang"])
		{
			$this->session->setLang($a_usuario["fk_idioma"]);
		}//if
		
		if($b_admin)
		{
			$this->b_admin_revalidado = true;
		}//if
		$this->b_usuario_revalidado = true;
	}//fun revalidarSesion
	
	
	//A un XHR (X-Requested-With) se le responde 401: si siguiera la redirección, recibiría el login.
	private function negarSesion($s_destino)
	{
		if(strcasecmp((string)@$_SERVER["HTTP_X_REQUESTED_WITH"], "XMLHttpRequest") === 0)
		{
			http_response_code(401);
			header("Content-Type: text/plain; charset=UTF-8");
			die(escapar(t("text_sesion_caducada")));
		}//if
		
		$this->redirigir($s_destino);
	}//fun negarSesion
	
	
	//final: una subclase no puede fingir que ha comprobado el administrador ni el usuario.
	final public function adminRevalidado()
	{
		return $this->b_admin_revalidado === true;
	}//fun adminRevalidado
	
	
	final public function usuarioRevalidado()
	{
		return $this->b_usuario_revalidado === true;
	}//fun usuarioRevalidado
	
	
	//Guarda la clave, no el texto: tras cambiar de idioma debe pintarse en el nuevo.
	protected function guardarFlash($s_color, $s_clave)
	{
		$this->session->data["flash"] = array("color" => $s_color, "clave" => $s_clave);
		$this->session->actualiza();
	}//fun guardarFlash
	
	
	protected function leerFlash()
	{
		if(!isset($this->session->data["flash"]))
		{
			return "";
		}//if
		
		$a_flash = $this->session->data["flash"];
		unset($this->session->data["flash"]);
		$this->session->actualiza();
		
		$tpl = new Template("html/p_color");
		$tpl->vars["color"] = $a_flash["color"];
		$tpl->vars["text"] = t($a_flash["clave"]);
		return $tpl->get();
	}//fun leerFlash
	
	
	//Para los formularios con campos password_cifrado. Devuelve el aviso que se pinta junto al formulario.
	protected function prepararCifrado()
	{
		$tpl = new Template("html/p_color");
		$tpl->vars["color"] = "Red";
		
		$s_publica = Cifrado::clavePublica();
		if($s_publica === false)
		{
			$tpl->vars["text"] = t("text_cifrado_no_disponible");
			return $tpl->get();
		}//if
		
		$a_vars = array("cfw_clave_publica" => $s_publica,
						"cfw_nonce" => $this->session->nuevoNonce(),
						"cfw_textos_cifrado" => array("no_disponible" => t("text_cifrado_no_disponible"), "pass_no_valida" => t("text_pass_no_valida")));
		foreach($a_vars as $s_nombre=>$valor)
		{
			$tpljs = new Template("html/js_var");
			$tpljs->vars["nombre"] = $s_nombre;
			$tpljs->vars["valor"] = json_js($valor);
			$this->vars["js"] .= $tpljs->get();
		}//foreach
		$this->add_include("js",$this->config["urlbase"]."js/cfw/forge-1.4.2.min.js");
		$this->add_include("js",$this->config["urlbase"]."js/cfw/cifrado.js?v=2");
		
		$tpl->vars["text"] = t("text_requiere_javascript");
		return "<noscript>".$tpl->get()."</noscript>";
	}//fun prepararCifrado
	
	
	//Devuelve campo => contraseña, con "" en los que llegan vacíos, o false. El nonce se gasta una vez por petición.
	protected function leerPassCifradas($a_campos)
	{
		$this->s_fallo_cifrado = "";
		$a_pass = array();
		$b_hay = false;
		foreach($a_campos as $s_campo)
		{
			$a_pass[$s_campo] = "";
			if(isset($_POST[$s_campo]) && $_POST[$s_campo] !== "")
			{
				$b_hay = true;
			}//if
		}//foreach
		
		if(!$b_hay)
		{
			return $a_pass;
		}//if
		
		if(!Cifrado::clavePrivada())
		{
			$this->s_fallo_cifrado = "clave";
			return false;
		}//if
		
		$b_ok = true;
		$s_nonce = null;
		foreach($a_campos as $s_campo)
		{
			$valor = isset($_POST[$s_campo]) ? $_POST[$s_campo] : "";
			if($valor === "")
			{
				continue;
			}//if
		
			$s_claro = Cifrado::descifrar($valor);
			$a_partes = is_string($s_claro) ? explode("|",$s_claro,4) : array();
			if(count($a_partes) !== 4 || $a_partes[0] !== "1" || $a_partes[2] !== $s_campo || ($s_nonce !== null && $a_partes[1] !== $s_nonce))
			{
				$b_ok = false;
				continue;
			}//if
		
			$s_nonce = $a_partes[1];
			$a_pass[$s_campo] = $a_partes[3];
		}//foreach
		
		$b_nonce = $s_nonce !== null && $this->session->consumirNonce($s_nonce);
		if(!$b_ok || !$b_nonce)
		{
			$this->s_fallo_cifrado = "dato";
			return false;
		}//if
		
		return $a_pass;
	}//fun leerPassCifradas
	
	
	//Mensaje para un fallo de leerPassCifradas.
	protected function textoFalloCifrado()
	{
		return t($this->s_fallo_cifrado === "clave" ? "text_problema_reintentar" : "text_formulario_caducado");
	}//fun textoFalloCifrado


	//pass y pass_confirm cifradas de un formulario de usuario: el error que pintar o el hash ("" si llega vacía y no es obligatoria).
	protected function passFormularioUsuario($b_obligatoria)
	{
		$a_pass = $this->leerPassCifradas(array("pass","pass_confirm"));
		if($a_pass === false)
		{
			return array("error" => $this->textoFalloCifrado(), "hash" => "");
		}//if
		if($a_pass["pass"] !== $a_pass["pass_confirm"])
		{
			return array("error" => t("text_pass_distintas"), "hash" => "");
		}//if
		if($a_pass["pass"] === "")
		{
			return array("error" => $b_obligatoria ? t("text_users_email_pass") : "", "hash" => "");
		}//if

		$s_hash = pass_hash($a_pass["pass"]);
		if($s_hash === false)
		{
			return array("error" => t("text_pass_no_valida"), "hash" => "");
		}//if
		return array("error" => "", "hash" => $s_hash);
	}//fun passFormularioUsuario


	//Si guardar $a_datos en el usuario $id dejaría sin acceso de administrador al que está en sesión.
	protected function seQuedariaSinAcceso($id,$a_datos){
		if((int)$id !== (int)$this->session->data["id_usuario"]){
			return false;
		}
		return (isset($a_datos["activo"]) && $a_datos["activo"] !== "1")
			|| (isset($a_datos["borrado"]) && $a_datos["borrado"] !== "0")
			|| (isset($a_datos["fk_tipo_usuario"]) && $a_datos["fk_tipo_usuario"] !== "1");
	}//fun seQuedariaSinAcceso
	
	
	protected function hayArchivoEnviado(){
		foreach($_FILES as $file){
			if($this->archivoEnviado($file)){
				return true;
			}
		}
		return false;
	}//fun hayArchivoEnviado
	
	
	//Un campo múltiple (name[]) trae error como array: vacío si todos son UPLOAD_ERR_NO_FILE.
	protected function archivoEnviado($file){
		$a_errores = (array)@$file["error"];
		$b_enviado = false;
		array_walk_recursive($a_errores,function($error) use (&$b_enviado){
			if($error !== UPLOAD_ERR_NO_FILE){
				$b_enviado = true;
			}
		});
		return $b_enviado;
	}//fun archivoEnviado
	
	
	//Página pedida (acotada a 1..paginas), total de páginas y filas por página para Orm::getAllPaginado.
	protected function datosPaginacion($orm, $pag, $i_por_pagina)
	{
		$i_por_pagina = (int)$i_por_pagina;
		if($i_por_pagina < 1)
		{
			$i_por_pagina = (int)$this->config["db.limit"];
		}//if
		if($i_por_pagina < 1)
		{
			$i_por_pagina = 1000;
		}//if
		
		$i_paginas = max(1, (int)ceil((int)$orm->getTotal() / $i_por_pagina));
		
		$s_pag = is_scalar($pag) ? (string)$pag : "";
		$i_pagina = 1;
		if(ctype_digit($s_pag) && (int)$s_pag >= 1)
		{
			$i_pagina = min((int)$s_pag, $i_paginas);
		}//if
		
		return array("pagina" => $i_pagina, "paginas" => $i_paginas, "por_pagina" => $i_por_pagina);
	}//fun datosPaginacion
	
	
	//Enlaces a $s_url.<n>; vacío si solo hay una página.
	protected function enlacesPaginacion($s_url, $i_pagina, $i_paginas)
	{
		$i_pagina = (int)$i_pagina;
		$i_paginas = (int)$i_paginas;
		if($i_paginas <= 1)
		{
			return "";
		}//if
		
		$a_enlaces = array("primera" => 1, "anterior" => $i_pagina - 1, "siguiente" => $i_pagina + 1, "ultima" => $i_paginas);
		$tpl = new Template("paginacion");
		foreach($a_enlaces as $s_nombre=>$i_destino)
		{
			$s_texto = t("text_paginacion_".$s_nombre);
			$b_activo = ($s_nombre === "primera" || $s_nombre === "anterior") ? $i_pagina > 1 : $i_pagina < $i_paginas;
			$tpl->vars[$s_nombre] = $b_activo ? '<a href="'.escapar($s_url.$i_destino).'">'.$s_texto.'</a>' : $s_texto;
		}//foreach
		$tpl->vars["texto"] = t("text_paginacion_pagina", array("pagina" => $i_pagina, "paginas" => $i_paginas));
		
		return $tpl->get();
	}//fun enlacesPaginacion
	
	
	function set_vars($vars)
	{
		if(is_array($vars))
		{
			foreach($vars as $id=>$var)
			{
				$this->vars[$id] = $var;
			}//foreach
		}//if
    }//fun set_vars
	
	
	function show($tpl_aux)
	{
		
		$this->session->data["paginas"]++;
		$this->session->actualiza();
		
		//Con la sesión del momento: tras un login sale y tras un logout no.
		if(!isset($tpl_aux->vars["boton_salir"]))
		{
			$tpl_aux->vars["boton_salir"] = "";
			if($this->session->isUserLogged())
			{
				$tpl_salir = new Template("html/form_salir");
				$tpl_salir->vars["urlbase"] = $this->config["urlbase"];
				$tpl_aux->vars["boton_salir"] = $tpl_salir->get();
			}//if
		}//if
		
		$this->set_vars($tpl_aux->vars);
		$this->vars["body"] = $tpl_aux->get();
		
		if(!isset($this->vars["page_title"]))
		{
			$this->vars["page_title"] = $this->config["name"];
		}//if
		if($this->vars["page_description"] == "")
		{
			$this->vars["page_description"] = $this->config["description"];
		}//if
		if($this->vars["page_keywords"] == "")
		{
			$this->vars["page_keywords"] = $this->config["keywords"];
		}//if
		
		if(!$this->session->isUserAdmin() && @$this->config["analytics"] != "" && !$this->config["desarrollo"]){
			$tpl_analytics = new Template("html/analytics");
			$tpl_analytics->vars["codigo"] = json_js((string)$this->config["analytics"]);
			$tpl_analytics->vars["ruta_cookie"] = json_js($this->session->rutaCookie());
			$this->vars["analytics"] = $tpl_analytics->get();
		}//if
		
		$this->vars["urlbase"] = $this->config["urlbase"];
		//Estáticos del sitio, si existen: los mira PHP para no dar un 404 en cada página.
		$s_path = $this->config["pathbase"];
		$this->vars["favicon"] = is_file($s_path."img/favicon.svg") ? "img/favicon.svg" : "img/cfw/favicon.svg";
		$this->vars["css_sitio"] = "";
		if(is_file($s_path."css/sitio.css") && is_readable($s_path."css/sitio.css"))
		{
			$this->vars["css_sitio"] = '<link rel="stylesheet" type="text/css" href="'.escapar($this->config["urlbase"].'css/sitio.css?v='.filemtime($s_path."css/sitio.css")).'" >';
		}//if
		$this->vars["js_sitio"] = "";
		if(is_file($s_path."js/sitio.js") && is_readable($s_path."js/sitio.js"))
		{
			$tpl_js = new Template("html/js");
			$tpl_js->vars["ruta"] = escapar($this->config["urlbase"]."js/sitio.js?v=".filemtime($s_path."js/sitio.js"));
			$this->vars["js_sitio"] = $tpl_js->get();
		}//if
		//Con un actual() redefinido, <html lang> solo lleva un código como los de disponibles().
		$s_lang = GestorIdiomas::actual();
		if(!is_string($s_lang) || !preg_match('/^[a-z]{2}$/D', $s_lang))
		{
			$s_lang = GestorIdiomas::porDefecto();
		}//if
		$this->vars["lang_actual"] = (is_string($s_lang) && preg_match('/^[a-z]{2}$/D', $s_lang)) ? $s_lang : "es";
		
		$tpl = new Template("cascara");
		
		$tpl->set_vars($this->vars);
		
		if(count($this->errores) >= 1)
		{
			$this->showError();
		}//if
		
		$tpl->show();
	}//fun show
	
	
	function get_menu($selected = "main"){
		$tpl = new Template("menu");
		$vars = array();
		$vars["class_".$selected] = 'class="active" ';
		
		if($this->session->isUserAdmin()){
			$vars["admin"] = t("text_menu_admin");
			$vars["url_admin"] = "admin";
		}
		
		
		$vars["enlaces_usuario"] = "";
		if($this->session->isUserLogged()){
			$vars["enlaces_usuario"] .= '<li '.($selected === "cuenta" ? 'class="active" ' : '').'><a href="'.$this->config["urlbase"].'admin/cuenta">'.t("text_menu_cuenta").'</a></li>';
		}
		if($this->session->isUserAdmin()){
			$vars["enlaces_usuario"] .= '<li '.($selected === "usuarios" ? 'class="active" ' : '').'><a href="'.$this->config["urlbase"].'admin/users">'.t("text_usuarios").'</a></li>';
			$vars["enlaces_usuario"] .= '<li '.($selected === "idiomas" ? 'class="active" ' : '').'><a href="'.$this->config["urlbase"].'admin/idiomas">'.t("text_menu_idiomas").'</a></li>';
		}
		
		//Con sesión, el cierre por POST con csrf; sin ella, el enlace al login.
		if($this->session->isUserLogged()){
			$tpl_salir = new Template("html/form_salir");
			$tpl_salir->vars["urlbase"] = $this->config["urlbase"];
			$vars["enlace_sesion"] = '<li>'.$tpl_salir->get().'</li>';
		}else{
			$vars["enlace_sesion"] = '<li '.($selected === "login" ? 'class="active" ' : '').'><a href="'.$this->config["urlbase"].'login">'.t("text_menu_login").'</a></li>';
		}
		
		$tpl->set_vars($vars);
		//muere($tpl->vars,1);
		$tpl->set_vars($this->config);
		
		return $tpl->get();
	}//fun get_menu
	
	
	function add_include($tipo, $ruta){
		$tpl = new Template("html/".$tipo);
		
		$vars["ruta"] = $ruta;
		$tpl->set_vars($vars);
		
		$this->vars[$tipo] .= $tpl->get();
	}//fun get_menu
}//class
