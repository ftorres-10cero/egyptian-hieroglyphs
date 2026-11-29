/**
 * Registro del bloque "Jeroglíficos egipcios (MdC)".
 */
import { registerBlockType } from '@wordpress/blocks';
import './style.scss';
import './index.scss';
import Edit from './edit';
import save from './save';
import metadata from './block.json';

// Solo edit/save: título, descripción y palabras clave llegan traducidos desde
// la definición registrada en PHP (register_block_type + .mo). Repartir aquí
// ...metadata los sobrescribía con el inglés de block.json.
registerBlockType( metadata.name, {
	edit: Edit,
	save,
} );
