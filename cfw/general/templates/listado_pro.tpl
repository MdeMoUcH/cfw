<div class="panel-body">
<div class="tabla_desplazable">
<table id="tabla" name="tabla" width="100%" class="table table-striped sortable" data-url-edicion="{editfield_url}" data-csrf="{csrf}" data-error-edicion="{error_edicion}" data-error-conexion="{error_conexion}" data-sesion-caducada="{sesion_caducada}" data-texto-guardar="{texto_guardar}" data-texto-cancelar="{texto_cancelar}">
<thead>
<tr>
	<th width="30px" class="nosort noedit th_listado"></th>
	<th width="70px" class="sortfirstasc noedit th_listado" id="id">{text_col_id}</th>
	<th id="nombre" class="noedit th_listado">{text_col_nombre}</th>
	<th width="120px" class="nosort noedit th_listado">{text_col_acciones}</th>
</tr>
</thead>
{elementos}
</table>
</div>
<script type="text/javascript">
function borrar(s_url){
	if(confirm({confirmar_borrado_json})){
		var form = document.createElement("form");
		form.method = "post";
		form.action = s_url;
		var input = document.createElement("input");
		input.type = "hidden";
		input.name = "csrf";
		input.value = "{csrf}";
		form.appendChild(input);
		document.body.appendChild(form);
		form.submit();
	}
}
</script>
</div>
