/*** CFW ***/

//Orden por columnas (table.sortable) y edición en línea (table.editable), sin dependencias. No crea ids.
(function(){

	//Separador decimal del lang de <html>, con Intl; si no se puede saber, el punto.
	var a_decimales = {};
	function decimalIdioma(){
		var s_lang = document.documentElement ? document.documentElement.lang : "";
		if(!s_lang || !window.Intl || !Intl.NumberFormat){
			return ".";
		}
		if(!a_decimales.hasOwnProperty(s_lang)){
			var s_decimal = ".";
			try{
				var a_partes = new Intl.NumberFormat(s_lang).formatToParts(1.1);
				for(var i = 0; i < a_partes.length; i++){
					if(a_partes[i].type === "decimal"){
						s_decimal = a_partes[i].value;
					}
				}
			}catch(e){}
			a_decimales[s_lang] = s_decimal;
		}
		return a_decimales[s_lang];
	}

	//Convierte "1.234,50" en 1234.5 sabiendo cuál es el separador decimal; el otro es el de miles.
	function aNumero(s_num, s_decimal){
		var s_miles = s_decimal === "," ? "." : ",";
		var f_num = parseFloat(s_num.split(s_miles).join("").split(s_decimal).join("."));
		return isNaN(f_num) ? 0 : f_num;
	}

	//Con los dos separadores, el último es el decimal; con uno o ninguno, devuelve "".
	function decimalPorOrden(s_num){
		var i_punto = s_num.lastIndexOf(".");
		var i_coma = s_num.lastIndexOf(",");
		if(i_punto !== -1 && i_coma !== -1){
			return i_punto > i_coma ? "." : ",";
		}
		return "";
	}

	var re_fecha = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2})(?:\.(\d+))?)?(Z|[-+]\d{2}:?\d{2})?)?$/i;

	//En el orden de detección: el primero que cumplen todas las celdas no vacías.
	var a_tipos = {
		"date-iso": {
			patron: re_fecha,
			//Instante en ms; sin zona, hora local.
			normal: function(s){
				var a = s.match(re_fecha);
				if(!a){
					return 0;
				}
				var i_ms = a[7] ? parseInt((a[7] + "00").substring(0, 3), 10) : 0;
				var a_partes = [+a[1], +a[2] - 1, +a[3], +(a[4] || 0), +(a[5] || 0), +(a[6] || 0), i_ms];
				if(!a[8]){
					return new Date(a_partes[0], a_partes[1], a_partes[2], a_partes[3], a_partes[4], a_partes[5], a_partes[6]).getTime();
				}
				var i_utc = Date.UTC(a_partes[0], a_partes[1], a_partes[2], a_partes[3], a_partes[4], a_partes[5], a_partes[6]);
				if(a[8].toUpperCase() === "Z"){
					return i_utc;
				}
				var s_zona = a[8].replace(":", "");
				var i_min = parseInt(s_zona.substring(1, 3), 10) * 60 + parseInt(s_zona.substring(3, 5), 10);
				return i_utc - (s_zona.charAt(0) === "-" ? -i_min : i_min) * 60000;
			}
		},
		"currency": {
			//Símbolo delante o detrás: $, libra, yen, euro y signo de moneda.
			patron: /^\s*-?\s*[$\u00a3\u00a5\u20ac\u00a4]|[$\u00a3\u00a5\u20ac\u00a4]\s*$/,
			//Sin mirar el idioma: un único separador es de miles si se repite o le siguen 3 dígitos.
			normal: function(s){
				var b_negativo = s.indexOf("-") !== -1;
				var s_num = s.replace(/[^\d.,]/g, "");
				var s_decimal = decimalPorOrden(s_num);
				if(s_decimal === ""){
					var s_sep = s_num.indexOf(".") !== -1 ? "." : ",";
					var i_pos = s_num.indexOf(s_sep);
					var b_miles = i_pos === -1 || i_pos !== s_num.lastIndexOf(s_sep) || s_num.length - i_pos - 1 === 3;
					s_decimal = b_miles ? (s_sep === "." ? "," : ".") : s_sep;
				}
				var f_num = aNumero(s_num, s_decimal);
				return b_negativo ? -f_num : f_num;
			}
		},
		"number": {
			patron: /^[-+]?\d*[.,]?\d+(?:[eE][-+]?\d+)?/,
			//El primer número del texto; con un único separador, decide el lang de <html>.
			normal: function(s){
				var a_num = s.match(/[-+]?(?:\d[\d.,]*|[.,]\d+)(?:[eE][-+]?\d+)?/);
				if(!a_num){
					return 0;
				}
				var s_decimal = decimalPorOrden(a_num[0]);
				return aNumero(a_num[0], s_decimal !== "" ? s_decimal : decimalIdioma());
			}
		}
	};

	function texto(o_celda){
		return o_celda ? o_celda.textContent.trim() : "";
	}

	function cabeceras(o_tabla){
		var o_thead = o_tabla.tHead;
		if(!o_thead || !o_thead.rows.length){
			return [];
		}
		return o_thead.rows[o_thead.rows.length - 1].cells;
	}

	function filas(o_tabla){
		return o_tabla.tBodies.length ? Array.prototype.slice.call(o_tabla.tBodies[0].rows) : [];
	}

	function tipoColumna(o_th, a_textos){
		var a_forzados = ["text", "number", "currency", "date-iso"];
		for(var i = 0; i < a_forzados.length; i++){
			if(o_th.classList.contains(a_forzados[i])){
				return a_forzados[i];
			}
		}
		var a_llenos = a_textos.filter(function(s){ return s !== ""; });
		if(!a_llenos.length){
			return "text";
		}
		var a_orden = ["date-iso", "currency", "number"];
		for(var j = 0; j < a_orden.length; j++){
			var o_tipo = a_tipos[a_orden[j]];
			if(a_llenos.every(function(s){ return o_tipo.patron.test(s); })){
				return a_orden[j];
			}
		}
		return "text";
	}

	function comparadorTexto(){
		var s_lang = document.documentElement ? document.documentElement.lang : "";
		try{
			return new Intl.Collator(s_lang || undefined, {numeric: true, sensitivity: "base"}).compare;
		}catch(e){
			return new Intl.Collator(undefined, {numeric: true, sensitivity: "base"}).compare;
		}
	}

	function ordenar(o_tabla, o_th, b_asc){
		var i_col = o_th.cellIndex;
		var a_filas = filas(o_tabla);
		var a_textos = a_filas.map(function(o_tr){ return texto(o_tr.cells[i_col]); });
		var s_tipo = tipoColumna(o_th, a_textos);
		var f_comparar;
		var a_claves;
		if(s_tipo === "text"){
			f_comparar = comparadorTexto();
			a_claves = a_textos;
		}else{
			f_comparar = function(a, b){ return a < b ? -1 : (a > b ? 1 : 0); };
			a_claves = a_textos.map(function(s){ return s === "" ? null : a_tipos[s_tipo].normal(s); });
		}
		var a_indices = a_filas.map(function(o_tr, i){ return i; });
		a_indices.sort(function(a, b){
			var b_vacia_a = a_textos[a] === "";
			var b_vacia_b = a_textos[b] === "";
			//Las vacías, al final en los dos sentidos.
			if(b_vacia_a !== b_vacia_b){
				return b_vacia_a ? 1 : -1;
			}
			var i_res = b_vacia_a ? 0 : f_comparar(a_claves[a], a_claves[b]);
			if(!b_asc){
				i_res = -i_res;
			}
			return i_res !== 0 ? i_res : a - b;
		});
		var o_tbody = o_tabla.tBodies[0];
		a_indices.forEach(function(i, n){
			var o_tr = a_filas[i];
			o_tr.classList.remove(n % 2 ? "rowodd" : "roweven");
			o_tr.classList.add(n % 2 ? "roweven" : "rowodd");
			o_tbody.appendChild(o_tr);
		});
		Array.prototype.forEach.call(cabeceras(o_tabla), function(o_otro){
			if(o_otro !== o_th){
				o_otro.removeAttribute("aria-sort");
				o_otro.classList.remove("sortasc", "sortdesc");
			}
		});
		o_th.setAttribute("aria-sort", b_asc ? "ascending" : "descending");
		o_th.classList.remove(b_asc ? "sortdesc" : "sortasc");
		o_th.classList.add(b_asc ? "sortasc" : "sortdesc");
	}

	function prepararOrden(o_tabla){
		Array.prototype.forEach.call(cabeceras(o_tabla), function(o_th){
			if(o_th.classList.contains("nosort")){
				return;
			}
			o_th.classList.add("sortcol");
			var o_boton = document.createElement("button");
			o_boton.type = "button";
			while(o_th.firstChild){
				o_boton.appendChild(o_th.firstChild);
			}
			o_th.appendChild(o_boton);
			//En el th: el clic en su relleno también ordena; Enter y Espacio llegan como clic del botón.
			o_th.addEventListener("click", function(){
				ordenar(o_tabla, o_th, o_th.getAttribute("aria-sort") !== "ascending");
			});
		});
		Array.prototype.some.call(cabeceras(o_tabla), function(o_th){
			if(o_th.classList.contains("nosort")){
				return false;
			}
			if(o_th.classList.contains("sortfirstasc") || o_th.classList.contains("sortfirstdesc")){
				ordenar(o_tabla, o_th, o_th.classList.contains("sortfirstasc"));
				return true;
			}
			return false;
		});
	}


	//Edición en línea.
	var a_abiertas = new WeakMap();

	function cabeceraDe(o_td){
		return cabeceras(o_td.closest("table"))[o_td.cellIndex] || null;
	}

	function esEditable(o_td){
		if(!o_td || o_td.tagName !== "TD" || o_td.classList.contains("noedit")){
			return false;
		}
		var o_tabla = o_td.closest("table");
		var o_tr = o_td.parentNode;
		if(!o_tabla || !o_tabla.classList.contains("editable") || !o_tr.parentNode || o_tr.parentNode.tagName !== "TBODY"){
			return false;
		}
		var o_th = cabeceraDe(o_td);
		return !!o_th && !o_th.classList.contains("noedit");
	}

	//La clase solo se cambia si hace falta: así el observador no se realimenta.
	function marcarEditables(o_tabla){
		filas(o_tabla).forEach(function(o_tr){
			Array.prototype.forEach.call(o_tr.cells, function(o_td){
				var b_editable = esEditable(o_td);
				if(b_editable && !o_td.classList.contains("celda-editable")){
					o_td.classList.add("celda-editable");
					o_td.setAttribute("tabindex", "0");
				}else if(!b_editable && o_td.classList.contains("celda-editable")){
					o_td.classList.remove("celda-editable");
					o_td.removeAttribute("tabindex");
				}
			});
		});
	}

	function dato(o_tabla, s_nombre, s_defecto){
		var s = o_tabla.getAttribute("data-" + s_nombre);
		return s ? s : s_defecto;
	}

	function decodificar(s){
		return new DOMParser().parseFromString(s, "text/html").documentElement.textContent;
	}

	function mismoOrigen(s_url){
		try{
			return new URL(s_url, document.baseURI || window.location.href).origin === window.location.origin;
		}catch(e){
			return false;
		}
	}

	function abrir(o_td){
		if(a_abiertas.has(o_td)){
			return;
		}
		var o_tabla = o_td.closest("table");
		var o_th = cabeceraDe(o_td);
		var o_estado = {previo: o_td.innerHTML, enviando: false};
		a_abiertas.set(o_td, o_estado);

		var o_form = document.createElement("form");
		var o_input = document.createElement("input");
		o_input.type = "text";
		o_input.value = texto(o_td);
		o_input.setAttribute("aria-label", texto(o_th));
		var o_guardar = document.createElement("button");
		o_guardar.type = "submit";
		o_guardar.textContent = dato(o_tabla, "texto-guardar", "Guardar");
		var o_cancelar = document.createElement("button");
		o_cancelar.type = "button";
		o_cancelar.textContent = dato(o_tabla, "texto-cancelar", "Cancelar");
		o_form.appendChild(o_input);
		o_form.appendChild(o_guardar);
		o_form.appendChild(o_cancelar);

		o_form.addEventListener("submit", function(e){
			e.preventDefault();
			enviar(o_td, o_input.value);
		});
		o_cancelar.addEventListener("click", function(){
			if(!o_estado.enviando){
				cerrar(o_td);
			}
		});
		o_form.addEventListener("keydown", function(e){
			if(e.key === "Escape" && !o_estado.enviando){
				e.preventDefault();
				cerrar(o_td);
			}
		});

		o_td.innerHTML = "";
		o_td.appendChild(o_form);
		o_input.focus();
		o_input.select();
	}

	//Devuelve la celda a su contenido anterior y el foco a ella.
	function cerrar(o_td){
		var o_estado = a_abiertas.get(o_td);
		if(!o_estado){
			return;
		}
		o_td.innerHTML = o_estado.previo;
		a_abiertas.delete(o_td);
		o_td.focus();
	}

	function enviar(o_td, s_valor){
		var o_estado = a_abiertas.get(o_td);
		if(!o_estado || o_estado.enviando){
			return;
		}
		o_estado.enviando = true;
		Array.prototype.forEach.call(o_td.querySelectorAll("input, button"), function(o){ o.disabled = true; });

		var o_tabla = o_td.closest("table");
		var o_th = cabeceraDe(o_td);
		var o_tr = o_td.parentNode;
		var s_url = o_tabla.getAttribute("data-url-edicion") || "";
		var o_cuerpo = new URLSearchParams();
		o_cuerpo.append("id", o_tr.getAttribute("data-id") || o_tr.id);
		o_cuerpo.append("field", (o_th && (o_th.getAttribute("data-campo") || o_th.id)) || "");
		o_cuerpo.append("value", s_valor);
		var o_cabeceras = {};
		//El token y la cabecera solo van a este sitio.
		if(mismoOrigen(s_url)){
			o_cuerpo.append("csrf", o_tabla.getAttribute("data-csrf") || "");
			o_cabeceras["X-Requested-With"] = "XMLHttpRequest";
		}

		var s_error_edicion = dato(o_tabla, "error-edicion", "Error");
		var fallar = function(s_msg){
			cerrar(o_td);
			alert(s_msg);
		};

		//Sin seguir redirecciones: un 307/308 reenviaría el csrf a su destino.
		fetch(s_url, {method: "POST", body: o_cuerpo, headers: o_cabeceras, credentials: "same-origin", redirect: "manual"}).then(function(o_resp){
			//Una redirección lleva al login u otra página: no es la respuesta de la edición.
			if(o_resp.type === "opaqueredirect" || o_resp.status === 401){
				fallar(dato(o_tabla, "sesion-caducada", s_error_edicion));
				return;
			}
			return o_resp.text().then(function(s_cuerpo){
				if(o_resp.status === 400){
					fallar(decodificar(s_cuerpo) || s_error_edicion);
				}else if(o_resp.status !== 200){
					fallar(s_error_edicion);
				}else{
					a_abiertas.delete(o_td);
					o_td.textContent = decodificar(s_cuerpo);
					o_td.focus();
				}
			});
		}).catch(function(){
			if(a_abiertas.has(o_td)){
				fallar(dato(o_tabla, "error-conexion", s_error_edicion));
			}
		});
	}

	function celdaDe(o_nodo){
		var o_td = o_nodo && o_nodo.closest ? o_nodo.closest("td") : null;
		return esEditable(o_td) ? o_td : null;
	}

	document.addEventListener("click", function(e){
		var o_td = celdaDe(e.target);
		if(!o_td || a_abiertas.has(o_td)){
			return;
		}
		var o_control = e.target.closest("a, button, input, select, textarea, label");
		if(o_control && o_td.contains(o_control)){
			return;
		}
		abrir(o_td);
	});

	document.addEventListener("keydown", function(e){
		var o_td = e.target;
		if(!o_td || o_td.tagName !== "TD" || (e.key !== "Enter" && e.key !== "F2") || !esEditable(o_td) || a_abiertas.has(o_td)){
			return;
		}
		e.preventDefault();
		abrir(o_td);
	});

	document.addEventListener("DOMContentLoaded", function(){
		Array.prototype.forEach.call(document.querySelectorAll("table.sortable"), prepararOrden);
		Array.prototype.forEach.call(document.querySelectorAll("table.editable"), marcarEditables);
		//Una tabla que pasa a editable, o una cabecera que pierde noedit, después de cargar.
		if(window.MutationObserver){
			new MutationObserver(function(a_cambios){
				var a_tablas = [];
				a_cambios.forEach(function(o_cambio){
					var o_tabla = o_cambio.target.closest ? o_cambio.target.closest("table") : null;
					if(o_tabla && a_tablas.indexOf(o_tabla) === -1){
						a_tablas.push(o_tabla);
					}
				});
				a_tablas.forEach(marcarEditables);
			}).observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ["class"]});
		}
	});
})();
